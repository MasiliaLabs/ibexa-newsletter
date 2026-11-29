<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Campaign;

use Masilia\Contracts\IbexaSites\Site;
use Masilia\Contracts\IbexaSites\SiteAccessDefinition;
use Masilia\Contracts\IbexaSites\SiteRegistry;
use Masilia\Contracts\IbexaSites\SiteStatus;
use Masilia\IbexaNewsletter\Campaign\RegistrySiteGroups;
use Masilia\IbexaNewsletter\Campaign\SiteAccessChoices;
use PHPUnit\Framework\TestCase;

final class SiteGroupsTest extends TestCase
{
    /** @param list<string> $names */
    private function choices(array $names): SiteAccessChoices
    {
        return new readonly class($names) implements SiteAccessChoices {
            /** @param list<string> $names */
            public function __construct(private array $names)
            {
            }

            public function names(): array
            {
                return $this->names;
            }
        };
    }

    private function site(string $identifier, string $name, string ...$siteaccesses): Site
    {
        return new Site($identifier, $name, SiteStatus::Active, 2, 'standard', array_map(static fn (string $n): SiteAccessDefinition => new SiteAccessDefinition($n, ['eng-GB'], $n.'.test', null), $siteaccesses));
    }

    public function testTheLanguagesOfASiteAreUnderItAndWhatNoSiteHoldsIsASiteOfItsOwn(): void
    {
        $registry = $this->createStub(SiteRegistry::class);
        $registry->method('list')->willReturn([
            $this->site('imal_group', 'IMAL Initiative', 'site', 'site_fr', 'site_ar'),
            $this->site('empty_group', 'Not offered', 'unlisted'),
        ]);
        $groups = new RegistrySiteGroups($this->choices(['site', 'site_fr', 'africa', 'site_ar']), $registry);

        self::assertSame([
            ['site' => 'africa', 'name' => 'africa', 'siteaccesses' => ['africa']],
            ['site' => 'imal_group', 'name' => 'IMAL Initiative', 'siteaccesses' => ['site', 'site_ar', 'site_fr']],
        ], $groups->groups());
        self::assertSame('imal_group', $groups->siteOf('site_fr'));
        self::assertSame('africa', $groups->siteOf('africa'));
        self::assertNull($groups->siteOf('unlisted'), 'not a siteaccess of the newsletter');
        self::assertSame(['site', 'site_ar', 'site_fr'], $groups->siteaccessesOf('imal_group'));
        self::assertSame([], $groups->siteaccessesOf('nope'));
    }

    public function testWithoutTheRegistryEverySiteaccessIsASite(): void
    {
        $groups = new RegistrySiteGroups($this->choices(['site_fr', 'site']));

        self::assertSame([['site' => 'site', 'name' => 'site', 'siteaccesses' => ['site']], ['site' => 'site_fr', 'name' => 'site_fr', 'siteaccesses' => ['site_fr']]], $groups->groups());
        self::assertSame('site_fr', $groups->siteOf('site_fr'));
    }
}
