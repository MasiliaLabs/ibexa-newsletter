<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Settings;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\IbexaNewsletter\Persistence\ListSiteStore;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

/**
 * The settings of the newsletter for the site being served. Each is a parameter of the namespace "masilia_ibexa_newsletter" (the
 * config resolver of Ibexa gives the value of the siteaccess, else of its group, else of "default"); a setting that nobody says in
 * it is read where it used to be, "masilia_ibexa_blocks.newsletter.*" (deprecated), then keeps the default of the value object.
 * The name and the address that a site has in the registry of the sites come before the configured ones.
 *
 * @internal
 */
final class NewsletterSettingsProvider implements ResetInterface
{
    private const string NAMESPACE = 'masilia_ibexa_newsletter';

    /** The namespace of the settings before the newsletter had a package of its own. */
    private const string LEGACY = 'masilia_ibexa_blocks';

    /** @var array<string, array{0: bool, 1: mixed}> What the resolver said, for the request being served (see reset()) */
    private array $found = [];

    public function __construct(
        private readonly ConfigResolverInterface $config,
        private readonly ?ListSiteStore $links = null,
        private readonly ?SiteAccessServiceInterface $siteAccesses = null,
    ) {
    }

    /** Forgotten between two requests: a worker serves several sites, and the siteaccess of a request does not change. */
    public function reset(): void
    {
        $this->found = [];
    }

    /**
     * @return array{0: bool, 1: mixed} Whether the setting is said for the site, and its value
     */
    private function lookup(string $name, string $namespace): array
    {
        // The siteaccess being served is asked for by name: a resolver that does not follow a change of scope (the one of the registry of
        // sites does not) would otherwise answer for the siteaccess of the request, the admin the person works in, not the campaign's site.
        $scope = $this->siteAccesses?->getCurrent()?->name;

        return $this->found[$scope.'|'.$namespace.':'.$name] ??= $this->config->hasParameter($name, $namespace, $scope)
            ? [true, $this->config->getParameter($name, $namespace, $scope)]
            : [false, null];
    }

    /** The value of a setting of the newsletter: in its namespace, else where it used to be (`newsletter.<name>`), else $default. */
    private function setting(string $name, mixed $default = null): mixed
    {
        [$found, $value] = $this->lookup($name, self::NAMESPACE);
        if ($found) {
            return $value;
        }

        return $this->legacy('newsletter.'.$name, $name) ?? $default;
    }

    /** What an old namespace says, with the notice that says where to move it. */
    private function legacy(string $oldName, string $newName): mixed
    {
        [$found, $value] = $this->lookup($oldName, self::LEGACY);
        if (!$found) {
            return null;
        }
        trigger_deprecation('masilia/ibexa-newsletter', '1.0', 'The setting "%s.%s" is read for the newsletter: move it to "%s.%s".', self::LEGACY, $oldName, self::NAMESPACE, $newName);

        return $value;
    }

    /**
     * The list of the site being served: the one chosen for its siteaccess in the admin, else the `list_id` setting, else the default.
     * A read of the links that fails (the table is not made yet, before the migration) leaves the setting to answer.
     */
    private function listId(string $default): string
    {
        $current = $this->siteAccesses?->getCurrent()?->name;
        try {
            $linked = $current !== null ? $this->links?->listOf($current) : null;
        } catch (Throwable) {
            $linked = null;
        }

        return $linked ?? (string) $this->setting('list_id', $default);
    }

    /** The list the `list_id` setting names for the site being served, whatever was linked in the admin: where a site falls back to. */
    public function configuredListId(): string
    {
        return (string) $this->setting('list_id', (new NewsletterSettings())->listId);
    }

    /** Whether the newsletter is on for the current site. */
    public function enabled(): bool
    {
        return (bool) $this->setting('enabled', false);
    }

    public function settings(): NewsletterSettings
    {
        $d = new NewsletterSettings();
        $name = $this->siteName();
        $subject = (string) $this->setting('subject', '');
        $listName = (string) $this->setting('list_name', '');

        return new NewsletterSettings(
            fromAddress: $this->fromAddress(),
            subject: self::text($name, $subject, $d->subject, $d->subject.' — '.$name),
            listName: self::text($name, $listName, $d->listName, 'the '.$name.' newsletter'),
            confirmationTemplate: (string) $this->setting('confirmation_template', $d->confirmationTemplate),
            statusTemplate: (string) $this->setting('status_template', $d->statusTemplate),
            listId: $this->listId($d->listId),
            consentText: (string) $this->setting('consent_text', $d->consentText),
            consentVersion: (string) $this->setting('consent_version', $d->consentVersion),
            summaryFields: (string) $this->setting('summary_fields', $d->summaryFields),
            imageFields: (string) $this->setting('image_fields', $d->imageFields),
            imageVariation: (string) $this->setting('image_variation', $d->imageVariation),
            tracking: (bool) $this->setting('tracking', $d->tracking),
        );
    }

    /**
     * A text of the newsletter: the one the registry names (`$named`) when the site has a name there, unless the configured text
     * says `{site_name}` (where the name goes); the configured one (or the default) without a name.
     */
    public static function text(?string $name, string $configured, string $default, string $named): string
    {
        return match (true) {
            $name === null => $configured !== '' ? $configured : $default,
            str_contains($configured, '{site_name}') => str_replace('{site_name}', $name, $configured),
            default => $named,
        };
    }

    /** The name of the site in the registry of the sites, when it has one. */
    public function siteName(): ?string
    {
        [$found, $name] = $this->lookup('site_name', 'masilia_ibexa_sites');

        return $found && is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * How often a visitor may use an endpoint of the newsletter.
     *
     * @return array{limit: int|string, interval: string}|null Null when nothing is limited
     */
    public function rateLimit(string $name): ?array
    {
        $limit = $this->rate($name, 'limit');
        $interval = $this->rate($name, 'interval');
        if ($limit === null || $interval === null) {
            return null;
        }

        return ['limit' => $limit, 'interval' => (string) $interval];
    }

    /** A limit of an endpoint: in the namespace of the newsletter, else where it was ("masilia_ibexa_blocks.rate_limit"). */
    private function rate(string $name, string $key): mixed
    {
        $setting = 'rate_limit.'.$name.'.'.$key;
        [$found, $value] = $this->lookup($setting, self::NAMESPACE);

        return $found ? $value : $this->legacy($setting, $setting);
    }

    /** The address of the registry of the sites when the site has one, else the configured one (and, before, the one of the forms). */
    private function fromAddress(): ?string
    {
        [$found, $registry] = $this->lookup('site_email', 'masilia_ibexa_sites');
        if ($found && is_string($registry) && $registry !== '') {
            return $registry;
        }

        $configured = $this->setting('from_address');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        // The address of the forms of masilia/ibexa-blocks: only looked at (and said to be deprecated) when nothing better is said.
        $forms = $this->legacy('forms.from_address', 'from_address');

        return is_string($forms) && $forms !== '' ? $forms : null;
    }
}
