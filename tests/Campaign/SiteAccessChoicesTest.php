<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Campaign;

use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessServiceInterface;
use Ibexa\Core\MVC\Symfony\SiteAccessGroup;
use Masilia\IbexaNewsletter\Campaign\IbexaSiteAccessChoices;
use PHPUnit\Framework\TestCase;

final class SiteAccessChoicesTest extends TestCase
{
    public function testTheSitesThatVisitorsSeeAreOfferedAndTheOnesOfTheAdminAreNot(): void
    {
        $service = $this->createStub(SiteAccessServiceInterface::class);
        $service->method('getAll')->willReturn([
            new SiteAccess('site_fr', 'default', null, null, [new SiteAccessGroup('site_group'), new SiteAccessGroup('front_group')]),
            new SiteAccess('admin', 'default', null, null, [new SiteAccessGroup('admin_group')]),
            new SiteAccess('africa', 'default', null, null, []),
            new SiteAccess('technical', 'default', null, null, [new SiteAccessGroup('technical_group')]),
            new SiteAccess('admin_other', 'default', null, null, [new SiteAccessGroup('site_group'), new SiteAccessGroup('admin_group')]),
        ]);

        self::assertSame(['africa', 'site_fr'], (new IbexaSiteAccessChoices($service, 'admin_group', 'technical'))->names());
    }
}
