<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\Core\Variation\VariationHandler;
use Ibexa\Core\MVC\Symfony\Routing\UrlAliasRouter;
use Masilia\IbexaNewsletter\Persistence\Entity\Campaign;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

/**
 * The contents of a campaign, from the Ibexa repository. They are read as the site would show them to anyone: a content that is not
 * published, is hidden, has no location or cannot be found is left out (and said in the log), whoever picked it in the admin.
 *
 * @internal
 */
final readonly class IbexaContentItems implements ContentItems
{
    public function __construct(
        private Repository $repository,
        private ContentService $contents,
        private LocationService $locations,
        private UrlGeneratorInterface $router,
        private VariationHandler $variations,
        private ConfigResolverInterface $config,
        private NewsletterSettingsProvider $settings,
        private LoggerInterface $logger,
    ) {
    }

    public function for(Campaign $campaign): array
    {
        $items = [];
        foreach ($campaign->getContentIds() as $id) {
            try {
                $item = $this->repository->sudo(fn (): ?ContentItem => $this->item($id));
            } catch (Throwable $e) {
                $this->logger->warning('A content of a newsletter campaign is left out: {message}', ['id' => $id, 'message' => $e->getMessage()]);
                continue;
            }
            if ($item instanceof ContentItem) {
                $items[] = $item;
            }
        }

        return $items;
    }

    private function item(int $id): ?ContentItem
    {
        $content = $this->contents->loadContent($id);
        $info = $content->contentInfo;
        $locationId = $info->mainLocationId;
        if (!$info->isPublished() || $info->isHidden() || $locationId === null) {
            $this->logger->warning('A content of a newsletter campaign is left out: it is not published, is hidden or has no location.', ['id' => $id]);

            return null;
        }
        $location = $this->locations->loadLocation($locationId);
        if ($location->isInvisible()) {
            $this->logger->warning('A content of a newsletter campaign is left out: its location is not visible.', ['id' => $id]);

            return null;
        }
        $settings = $this->settings->settings();
        $language = $this->language($content);

        $values = [];
        foreach ($content->getFieldsByLanguage($language) as $field) {
            $values[$field->fieldDefIdentifier] = $field->value;
        }
        $path = $this->router->generate(UrlAliasRouter::URL_ALIAS_ROUTE_NAME, ['location' => $location], UrlGeneratorInterface::ABSOLUTE_PATH);

        return new ContentItem(
            $id,
            $content->getVersionInfo()->getName($language) ?? $content->getName() ?? (string) $id,
            ItemText::shorten((string) ItemText::firstFilled($values, ItemText::names($settings->summaryFields))),
            $this->image($content, $language, ItemText::names($settings->imageFields), $settings->imageVariation, $settings->baseUrl),
            ($settings->baseUrl ?? '').$path,
            $content,
        );
    }

    /** The first language of the siteaccess that the content has. */
    private function language(Content $content): string
    {
        foreach ((array) $this->config->getParameter('languages') as $code) {
            if (is_string($code) && in_array($code, $content->getVersionInfo()->languageCodes, true)) {
                return $code;
            }
        }

        return $content->contentInfo->mainLanguageCode;
    }

    /**
     * @param list<string> $names
     */
    private function image(Content $content, string $language, array $names, string $variation, ?string $baseUrl): ?string
    {
        foreach ($names as $name) {
            $field = $content->getField($name, $language);
            // An image field that holds an image has an id; any other field of these names is not one.
            if ($field === null || !is_object($field->value) || !property_exists($field->value, 'id') || ($field->value->id ?? null) === null) {
                continue;
            }
            try {
                $uri = $this->variations->getVariation($field, $content->getVersionInfo(), $variation)->uri;
            } catch (Throwable $e) {
                $this->logger->notice('An image of a newsletter campaign has no "{variation}" variation: {message}', ['variation' => $variation, 'message' => $e->getMessage()]);
                continue;
            }

            return self::absolute($uri, $baseUrl);
        }

        return null;
    }

    /** An address that starts with the origin (scheme, host, port) of the site: the language prefix of the base address is not part of a file's. */
    public static function absolute(string $uri, ?string $baseUrl): string
    {
        if (preg_match('#^https?://#i', $uri) === 1 || $baseUrl === null) {
            return $uri;
        }
        $parts = parse_url($baseUrl);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return $uri;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').'/'.ltrim($uri, '/');
    }
}
