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
        self::assertSame('https://acme.test/a.jpg', IbexaContentItems::absolute('https://cdn.test/a.jpg', 'https://acme.test'), 'the file is served on the host of the site');
        self::assertSame('https://acme.test/var/a.jpg?v=2', IbexaContentItems::absolute('http://localhost/var/a.jpg?v=2', 'https://acme.test/fr'), 'the host of the request is not the site');
        self::assertSame('https://acme.test/var/a.jpg', IbexaContentItems::absolute('https://admin.acme.test/var/a.jpg', 'https://acme.test'), 'nor is the admin');
    }

    public function testAContentIsLinkedOnTheSiteThatShowsItThePreferredOneWhenItDoes(): void
    {
        self::assertSame('site_fr', IbexaContentItems::choose(['site', 'site_fr'], 'site_fr'));
        self::assertSame('africa_integrates', IbexaContentItems::choose(['africa_integrates'], 'site'), 'a content of another site is linked on that site');
        self::assertNull(IbexaContentItems::choose([], 'site'));
        self::assertSame('africa_integrates', IbexaContentItems::choose(['technical', 'africa_integrates'], 'site_fr', ['technical' => 1, 'africa_integrates' => 3]), 'the site of its own, not the technical siteaccess whose root is the whole tree');
    }
}
