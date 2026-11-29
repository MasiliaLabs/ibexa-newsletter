<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Campaign;

use Masilia\IbexaNewsletter\Campaign\IbexaContentItems;
use PHPUnit\Framework\TestCase;

final class AbsoluteImageTest extends TestCase
{
    public function testAFileIsOnTheOriginOfTheSiteNotUnderItsLanguagePrefix(): void
    {
        self::assertSame('https://acme.test/var/site/storage/a.jpg', IbexaContentItems::absolute('/var/site/storage/a.jpg', 'https://acme.test/fr'));
        self::assertSame('http://localhost:8080/var/a.jpg', IbexaContentItems::absolute('var/a.jpg', 'http://localhost:8080/ar'));
        self::assertSame('https://cdn.test/a.jpg', IbexaContentItems::absolute('https://cdn.test/a.jpg', 'https://acme.test'));
        self::assertSame('/var/a.jpg', IbexaContentItems::absolute('/var/a.jpg', null), 'without a base address it stays as the variation gave it');
    }

    public function testAContentIsLinkedOnTheSiteThatShowsItThePreferredOneWhenItDoes(): void
    {
        self::assertSame('site_fr', IbexaContentItems::choose(['site', 'site_fr'], 'site_fr'));
        self::assertSame('africa_integrates', IbexaContentItems::choose(['africa_integrates'], 'site'), 'a content of another site is linked on that site');
        self::assertNull(IbexaContentItems::choose([], 'site'));
    }
}
