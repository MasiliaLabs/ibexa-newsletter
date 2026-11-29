<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Tracking;

use Masilia\Bundle\IbexaNewsletter\Controller\TrackingController;
use Masilia\IbexaNewsletter\Persistence\DoctrineEventStore;
use Masilia\IbexaNewsletter\Tests\Support\TestDatabase;
use Masilia\IbexaNewsletter\Tracking\EventType;
use Masilia\IbexaNewsletter\Tracking\TrackingLinks;
use Masilia\IbexaNewsletter\Tracking\TrackingSigner;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class TrackingTest extends TestCase
{
    private TrackingSigner $signer;

    protected function setUp(): void
    {
        $this->signer = new TrackingSigner('secret');
    }

    public function testASignedPayloadComesBackAndAnythingElseDoesNot(): void
    {
        $token = $this->signer->sign(['c' => 4, 's' => 9, 'u' => 'https://x.test/a?b=1&c=é']);

        self::assertSame(['c' => 4, 's' => 9, 'u' => 'https://x.test/a?b=1&c=é'], $this->signer->verify($token));
        self::assertNull((new TrackingSigner('other'))->verify($token), 'another key');
        self::assertNull($this->signer->verify($token.'x'));
        [$body, $mac] = explode('.', $token);
        self::assertNull($this->signer->verify($this->signer->sign(['c' => 5]).'.'.$mac), 'a signature of another payload');
        self::assertNull($this->signer->verify('nope'));
        self::assertNull($this->signer->verify($body));
    }

    public function testEveryLinkToASiteGoesThroughTheRedirectAndThePixelIsAdded(): void
    {
        $html = '<html><body><a href="https://acme.test/post?a=1&amp;b=2" class="x">Read</a> <a href=\'http://acme.test/other\'>Other</a> <a href="mailto:a@b.test">Mail</a> <a href="#top">Top</a> <a href="https://acme.test/subscription/unsubscribe/tok?c=3">Leave</a></body></html>';

        $out = (new TrackingLinks($this->signer))->decorate($html, 3, 7, 'https://acme.test/fr', ['https://acme.test/subscription/unsubscribe/tok']);

        preg_match_all('#href=["\']https://acme\.test/fr/newsletter/click/([^"\']+)["\']#', $out, $m);
        self::assertCount(2, $m[1]);
        self::assertSame(['c' => 3, 's' => 7, 'u' => 'https://acme.test/post?a=1&b=2'], $this->signer->verify($m[1][0]), 'the entity of the attribute is decoded once');
        self::assertSame('http://acme.test/other', $this->signer->verify($m[1][1])['u'] ?? null);
        self::assertStringContainsString('href="mailto:a@b.test"', $out);
        self::assertStringContainsString('href="#top"', $out);
        self::assertStringContainsString('href="https://acme.test/subscription/unsubscribe/tok?c=3"', $out, 'the link that leaves is not measured');
        self::assertMatchesRegularExpression('#<img src="https://acme\.test/fr/newsletter/open/[^"]+\.gif" width="1" height="1"[^>]*></body>#', $out);
    }

    public function testAMailWithoutABodyTagGetsThePixelAtTheEnd(): void
    {
        self::assertStringEndsWith('.gif" width="1" height="1" alt="" style="display:block;border:0;width:1px;height:1px;">', (new TrackingLinks($this->signer))->decorate('<p>Hi</p>', 1, 2, 'https://a.test'));
    }

    public function testTheRoutesCountOpeningsAndClicksAndRefuseWhatWasNotSigned(): void
    {
        $events = new DoctrineEventStore(TestDatabase::entityManager());
        $controller = new TrackingController($this->signer, $events, new NullLogger());

        $open = $controller->open($this->signer->sign(['c' => 1, 's' => 2]));
        self::assertSame('image/gif', $open->headers->get('Content-Type'));
        self::assertNotFalse(getimagesizefromstring((string) $open->getContent()), 'it is an image');
        self::assertStringContainsString('no-store', (string) $open->headers->get('Cache-Control'));

        $click = $controller->click($this->signer->sign(['c' => 1, 's' => 2, 'u' => 'https://acme.test/post']));
        self::assertSame(302, $click->getStatusCode());
        self::assertSame('https://acme.test/post', $click->headers->get('Location'));

        self::assertSame(404, $controller->open('forged.token')->getStatusCode());
        self::assertSame(404, $controller->click('forged.token')->getStatusCode());
        self::assertSame(404, $controller->click($this->signer->sign(['c' => 1, 's' => 2, 'u' => 'javascript:alert(1)']))->getStatusCode(), 'a signed address that is not http(s) is refused too');
        self::assertSame(404, $controller->click($this->signer->sign(['c' => 1, 's' => 2]))->getStatusCode());

        $counts = $events->counts(1);
        self::assertSame(['total' => 1, 'unique' => 1], $counts[EventType::Open->value]);
        self::assertSame(['total' => 1, 'unique' => 1], $counts[EventType::Click->value]);
        self::assertSame([['url' => 'https://acme.test/post', 'clicks' => 1, 'people' => 1]], $events->topLinks(1));
    }
}
