<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Settings;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\IbexaNewsletter\Persistence\DoctrineListSiteStore;
use Masilia\IbexaNewsletter\Persistence\ListSiteStore;
use Masilia\IbexaNewsletter\Settings\NewsletterSettingsProvider;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** The list of a site: the link chosen in the admin first, then the `list_id` setting, then "default". */
final class LinkedListTest extends TestCase
{
    private function provider(?string $current, ?ListSiteStore $links, ?string $setting): NewsletterSettingsProvider
    {
        $config = new readonly class($setting) implements ConfigResolverInterface {
            public function __construct(private ?string $setting)
            {
            }

            public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
            {
                return $this->setting;
            }

            public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
            {
                return $this->setting !== null && $paramName === 'list_id' && $namespace === 'masilia_ibexa_newsletter';
            }

            public function setDefaultNamespace(string $defaultNamespace): void
            {
            }

            public function getDefaultNamespace(): string
            {
                return 'masilia_ibexa_newsletter';
            }
        };
        $sites = $this->createStub(SiteAccessServiceInterface::class);
        $sites->method('getCurrent')->willReturn($current === null ? null : new SiteAccess($current));

        return new NewsletterSettingsProvider($config, $links, $sites);
    }

    public function testALinkComesBeforeTheSettingAndASiteWithoutOneKeepsItsSetting(): void
    {
        $links = new DoctrineListSiteStore(TestDatabase::entityManager());
        $links->replace('africa', ['africa_integrates']);

        self::assertSame('africa', $this->provider('africa_integrates', $links, 'default-setting')->settings()->listId);
        self::assertSame('default-setting', $this->provider('site', $links, 'default-setting')->settings()->listId);
        self::assertSame('default', $this->provider('site', $links, null)->settings()->listId);
        self::assertSame('default', $this->provider(null, $links, null)->settings()->listId, 'no siteaccess: the setting, then the default');
    }

    public function testATableThatIsNotThereYetLeavesTheSettingToAnswer(): void
    {
        $broken = new class implements ListSiteStore {
            public function all(): array
            {
                throw new RuntimeException('no such table');
            }

            public function listOf(string $siteaccess): ?string
            {
                throw new RuntimeException('no such table');
            }

            public function replace(string $list, array $siteaccesses): void
            {
            }

            public function forget(string $list): void
            {
            }
        };

        self::assertSame('kept', $this->provider('site', $broken, 'kept')->settings()->listId);
    }

    public function testTheSettingsAreAskedForTheSiteaccessBeingServedByNameNotForTheOneOfTheRequest(): void
    {
        // A resolver that answers for the siteaccess of the request unless it is told which one (the registry of sites is one).
        $config = new class implements ConfigResolverInterface {
            public function getParameter(string $paramName, ?string $namespace = null, ?string $scope = null): mixed
            {
                return 'site name of '.($scope ?? 'the request');
            }

            public function hasParameter(string $paramName, ?string $namespace = null, ?string $scope = null): bool
            {
                return $paramName === 'site_name';
            }

            public function setDefaultNamespace(string $defaultNamespace): void
            {
            }

            public function getDefaultNamespace(): string
            {
                return 'masilia_ibexa_newsletter';
            }
        };
        $sites = $this->createStub(SiteAccessServiceInterface::class);
        $sites->method('getCurrent')->willReturn(new SiteAccess('africa_integrates'));

        $name = (new NewsletterSettingsProvider($config, null, $sites))->siteName();

        self::assertSame('site name of africa_integrates', $name);
    }
}
