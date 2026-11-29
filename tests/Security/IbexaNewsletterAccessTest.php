<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Security;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Masilia\IbexaNewsletter\Campaign\SiteAccessChoices;
use Masilia\IbexaNewsletter\Security\IbexaNewsletterAccess;
use Masilia\IbexaNewsletter\Tests\Support\FakeSiteLists;
use PHPUnit\Framework\TestCase;

/** The access of the current user, from the permission resolver of Ibexa: the limitation "SiteAccess" evaluated on the siteaccess itself. */
final class IbexaNewsletterAccessTest extends TestCase
{
    private const array SITES = ['site' => 'imal', 'site_fr' => 'imal', 'africa' => 'africa'];

    /** @param bool|list<array<string, mixed>> $has What hasAccess says (true: no limitation); @param list<string> $covered The siteaccesses canUser says yes to */
    private function access(bool|array $has, array $covered = []): IbexaNewsletterAccess
    {
        $permissions = $this->createMock(PermissionResolver::class);
        $permissions->method('hasAccess')->willReturnCallback(static fn (string $module, string $function) => $module === 'masilia_newsletter' ? $has : false);
        $permissions->method('canUser')->willReturnCallback(static fn (string $module, string $function, object $object): bool => $module === 'masilia_newsletter' && $object instanceof SiteAccess && in_array($object->name, $covered, true));
        $sites = $this->createStub(SiteAccessServiceInterface::class);
        $sites->method('get')->willReturnCallback(static fn (string $name): SiteAccess => new SiteAccess($name));
        $choices = new readonly class(array_keys(self::SITES)) implements SiteAccessChoices {
            /** @param list<string> $names */
            public function __construct(private array $names)
            {
            }

            public function names(): array
            {
                return $this->names;
            }
        };

        return new IbexaNewsletterAccess($permissions, $sites, $choices, new FakeSiteLists(self::SITES));
    }

    public function testARoleWithoutLimitationCoversEverything(): void
    {
        $access = $this->access(true);

        self::assertTrue($access->unrestricted('send'));
        self::assertTrue($access->canSiteAccess('anything', 'send'));
        self::assertNull($access->allowedSiteAccesses('send'));
        self::assertNull($access->allowedLists('send'));
        self::assertTrue($access->canList('a list no site has', 'send'));
    }

    public function testARoleLimitedToSitesCoversThemAndTheListsTheyHave(): void
    {
        $access = $this->access([['limitation' => 'SiteAccess']], ['site_fr']);

        self::assertFalse($access->unrestricted('send'));
        self::assertTrue($access->canSiteAccess('site_fr', 'send'));
        self::assertFalse($access->canSiteAccess('africa', 'send'));
        self::assertSame(['site_fr'], $access->allowedSiteAccesses('send'));
        self::assertSame(['imal'], $access->allowedLists('send'));
        self::assertTrue($access->canList('imal', 'send'));
        self::assertFalse($access->canList('africa', 'send'));
        self::assertFalse($access->canList('orphan', 'send'), 'a list no site has is for an unlimited role only');
    }

    public function testARoleWithoutThePolicyCoversNothing(): void
    {
        $access = $this->access(false);

        self::assertFalse($access->canSiteAccess('site', 'send'));
        self::assertSame([], $access->allowedSiteAccesses('send'));
        self::assertSame([], $access->allowedLists('send'));
    }
}
