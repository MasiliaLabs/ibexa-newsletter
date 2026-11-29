<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Campaign;

use Masilia\IbexaNewsletter\Campaign\ScopedSiteLists;
use Masilia\IbexaNewsletter\Campaign\ScopeRunner;
use Masilia\IbexaNewsletter\Campaign\SiteAccessChoices;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;
use PHPUnit\Framework\TestCase;

final class ScopedSiteListsTest extends TestCase
{
    public function testEachSiteHasTheListItsOwnSettingNamesAndSitesThatShareOneAreTogether(): void
    {
        $lists = ['site' => 'imal', 'site_fr' => 'imal', 'africa' => 'africa', 'bare' => 'default'];
        $choices = new readonly class(array_keys($lists)) implements SiteAccessChoices {
            /** @param list<string> $names */
            public function __construct(private array $names)
            {
            }

            public function names(): array
            {
                return $this->names;
            }
        };
        $current = '';
        $config = new class($lists, $current) implements \Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface {
            /** @param array<string, string> $lists */
            public function __construct(private readonly array $lists, public string &$current)
            {
            }

            public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
            {
                return $this->lists[$this->current];
            }

            public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
            {
                return $namespace === 'masilia_ibexa_newsletter' && $paramName === 'list_id' && $this->current !== 'bare';
            }

            public function setDefaultNamespace(string $defaultNamespace): void
            {
            }

            public function getDefaultNamespace(): string
            {
                return 'masilia_ibexa_newsletter';
            }
        };
        $provider = new NewsletterSettingsProvider($config);
        $scope = new class($current, $provider) implements ScopeRunner {
            public function __construct(private string &$current, private readonly NewsletterSettingsProvider $provider)
            {
            }

            public function run(string $siteaccess, callable $callback): mixed
            {
                $this->current = $siteaccess;
                $this->provider->reset();

                return $callback();
            }
        };

        $sites = new ScopedSiteLists($choices, $scope, $provider);

        self::assertSame('imal', $sites->listOf('site_fr'));
        self::assertSame('default', $sites->listOf('bare'), 'a site that says nothing has the list "default"');
        self::assertNull($sites->listOf('admin'));
        self::assertSame(['site', 'site_fr'], $sites->sitesOf('imal'));
        self::assertSame(['africa'], $sites->sitesOf('africa'));
        self::assertSame([], $sites->sitesOf('nope'));
    }
}
