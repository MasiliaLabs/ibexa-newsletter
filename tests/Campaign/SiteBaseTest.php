<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Campaign;

use Masilia\IbexaNewsletter\Campaign\RouterSiteBase;
use Masilia\IbexaNewsletter\Tests\Support\SiteAwareUrls;
use PHPUnit\Framework\TestCase;

final class SiteBaseTest extends TestCase
{
    public function testTheBaseOfASiteIsItsHostAndPrefixAsTheRouterGivesThem(): void
    {
        $base = new RouterSiteBase(new SiteAwareUrls());

        self::assertSame('https://acme.test', $base->for('site'));
        self::assertSame('https://acme.test/fr', $base->for('site_fr'), 'with the language prefix, and no slash at the end');
        self::assertSame('https://africa.test', $base->for('africa'));
    }
}
