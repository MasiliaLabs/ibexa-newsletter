<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\IbexaNewsletter\Settings\NewsletterSettings;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;

/** The settings provider of the newsletter over fixed values, for the tests of the classes that read the settings of the site. */
final class TestSettings
{
    /**
     * @param array<string, mixed> $parameters The settings by namespace and dotted name: "masilia_ibexa_newsletter:from_address", and
     *                                         those of the registry of the sites as "masilia_ibexa_sites:site_email"
     */
    public static function fromParameters(array $parameters): NewsletterSettingsProvider
    {
        return new NewsletterSettingsProvider(new class($parameters) implements ConfigResolverInterface {
            /** @param array<string, mixed> $parameters */
            public function __construct(private array $parameters)
            {
            }

            public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
            {
                return $this->parameters[$namespace.':'.$paramName];
            }

            public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
            {
                return array_key_exists($namespace.':'.$paramName, $this->parameters);
            }

            public function setDefaultNamespace(string $defaultNamespace): void
            {
            }

            public function getDefaultNamespace(): string
            {
                return 'masilia_ibexa_newsletter';
            }
        });
    }

    public static function provider(?NewsletterSettings $newsletter = null): NewsletterSettingsProvider
    {
        $p = [];
        if ($newsletter !== null) {
            $p['masilia_ibexa_newsletter:enabled'] = true;
            $p['masilia_ibexa_newsletter:from_address'] = $newsletter->fromAddress;
            $p['masilia_ibexa_newsletter:subject'] = $newsletter->subject;
            $p['masilia_ibexa_newsletter:list_name'] = $newsletter->listName;
            $p['masilia_ibexa_newsletter:confirmation_template'] = $newsletter->confirmationTemplate;
            $p['masilia_ibexa_newsletter:status_template'] = $newsletter->statusTemplate;
            $p['masilia_ibexa_newsletter:list_id'] = $newsletter->listId;
        }

        return self::fromParameters($p);
    }
}
