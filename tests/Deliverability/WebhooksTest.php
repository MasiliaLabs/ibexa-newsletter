<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Deliverability;

use Masilia\IbexaNewsletter\Deliverability\BrevoWebhook;
use Masilia\IbexaNewsletter\Deliverability\GenericWebhook;
use Masilia\IbexaNewsletter\Deliverability\MailgunWebhook;
use Masilia\IbexaNewsletter\Deliverability\PostmarkWebhook;
use Masilia\IbexaNewsletter\Deliverability\WebhookRequest;
use Masilia\IbexaNewsletter\Tracking\EventType;
use PHPUnit\Framework\TestCase;

final class WebhooksTest extends TestCase
{
    /** @return list<array{EventType, string}> */
    private static function simple(?array $events): array
    {
        return array_map(static fn ($e): array => [$e->type, $e->email], $events ?? []);
    }

    public function testTheGenericFormatIsAuthenticatedByTheSignatureOfItsBody(): void
    {
        $body = (string) json_encode([['type' => 'hard_bounce', 'email' => 'a@x.test'], ['type' => 'complaint', 'email' => 'b@x.test'], ['type' => 'opened', 'email' => 'c@x.test'], ['type' => 'soft_bounce']]);
        $good = new WebhookRequest($body, ['x-newsletter-signature' => 'sha256='.hash_hmac('sha256', $body, 'secret')]);
        $adapter = new GenericWebhook();

        self::assertTrue($adapter->authenticate($good, 'secret'));
        self::assertFalse($adapter->authenticate($good, 'other'));
        self::assertFalse($adapter->authenticate(new WebhookRequest($body.' ', $good->headers), 'secret'), 'the body was changed');
        self::assertFalse($adapter->authenticate(new WebhookRequest($body), 'secret'));
        self::assertFalse($adapter->authenticate(new WebhookRequest($body, ['x-newsletter-signature' => hash_hmac('sha256', $body, 'secret')]), 'secret'), 'without the sha256= prefix');
        self::assertSame([[EventType::HardBounce, 'a@x.test'], [EventType::Complaint, 'b@x.test']], self::simple($adapter->events($good)));
        self::assertSame([[EventType::SoftBounce, 'z@x.test']], self::simple($adapter->events(new WebhookRequest('{"type":"soft_bounce","email":"z@x.test"}'))), 'one event, not a list');
        self::assertNull($adapter->events(new WebhookRequest('not json')));
    }

    public function testPostmarkAndBrevoShareASecretInTheAddressOrAHeaderAndSayWhatTheyMean(): void
    {
        foreach ([new PostmarkWebhook(), new BrevoWebhook()] as $adapter) {
            self::assertTrue($adapter->authenticate(new WebhookRequest('{}', [], ['token' => 's3']), 's3'));
            self::assertTrue($adapter->authenticate(new WebhookRequest('{}', ['x-webhook-token' => 's3']), 's3'));
            self::assertFalse($adapter->authenticate(new WebhookRequest('{}', [], ['token' => 'nope']), 's3'));
            self::assertFalse($adapter->authenticate(new WebhookRequest('{}'), 's3'));
            self::assertFalse($adapter->authenticate(new WebhookRequest('{}', [], ['token' => '']), ''), 'an empty secret opens nothing');
        }

        $postmark = new PostmarkWebhook();
        $of = static fn (array $d): array => self::simple($postmark->events(new WebhookRequest((string) json_encode($d))));
        self::assertSame([[EventType::HardBounce, 'a@x.test']], $of(['RecordType' => 'Bounce', 'Type' => 'HardBounce', 'Email' => 'a@x.test']));
        self::assertSame([[EventType::SoftBounce, 'a@x.test']], $of(['RecordType' => 'Bounce', 'Type' => 'Transient', 'Email' => 'a@x.test']));
        self::assertSame([[EventType::Complaint, 'a@x.test']], $of(['RecordType' => 'SpamComplaint', 'Email' => 'a@x.test']));
        self::assertSame([], $of(['RecordType' => 'Delivery', 'Email' => 'a@x.test']));

        $brevo = new BrevoWebhook();
        $b = static fn (string $event): array => self::simple($brevo->events(new WebhookRequest((string) json_encode(['event' => $event, 'email' => 'a@x.test']))));
        self::assertSame([[EventType::HardBounce, 'a@x.test']], $b('hard_bounce'));
        self::assertSame([[EventType::HardBounce, 'a@x.test']], $b('invalid_email'));
        self::assertSame([[EventType::SoftBounce, 'a@x.test']], $b('soft_bounce'));
        self::assertSame([[EventType::Complaint, 'a@x.test']], $b('spam'));
        self::assertSame([], $b('delivered'));
    }

    public function testMailgunSignsEachCallAndOldOnesAreRefused(): void
    {
        $now = 1_800_000_000;
        $sign = static fn (int $at, string $token = 'abc'): array => ['timestamp' => (string) $at, 'token' => $token, 'signature' => hash_hmac('sha256', $at.$token, 'key')];
        $adapter = new MailgunWebhook($now);
        $call = static fn (array $signature, array $event): WebhookRequest => new WebhookRequest((string) json_encode(['signature' => $signature, 'event-data' => $event]));

        self::assertTrue($adapter->authenticate($call($sign($now - 10), []), 'key'));
        self::assertFalse($adapter->authenticate($call($sign($now - 10), []), 'other'));
        self::assertFalse($adapter->authenticate($call($sign($now - 3600), []), 'key'), 'an hour old');
        self::assertFalse($adapter->authenticate($call(['timestamp' => (string) $now, 'token' => 'abc', 'signature' => 'forged'], []), 'key'));
        self::assertFalse($adapter->authenticate(new WebhookRequest('{}'), 'key'));

        $of = static fn (array $e): array => self::simple($adapter->events($call($sign($now), $e)));
        self::assertSame([[EventType::HardBounce, 'a@x.test']], $of(['event' => 'failed', 'severity' => 'permanent', 'recipient' => 'a@x.test']));
        self::assertSame([[EventType::SoftBounce, 'a@x.test']], $of(['event' => 'failed', 'severity' => 'temporary', 'recipient' => 'a@x.test']));
        self::assertSame([[EventType::Complaint, 'a@x.test']], $of(['event' => 'complained', 'recipient' => 'a@x.test']));
        self::assertSame([], $of(['event' => 'delivered', 'recipient' => 'a@x.test']));
    }
}
