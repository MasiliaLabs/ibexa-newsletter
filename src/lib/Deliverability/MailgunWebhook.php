<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Deliverability;

use Masilia\IbexaNewsletter\Tracking\EventType;

/**
 * Mailgun: its webhooks, at /newsletter/webhook/mailgun. Mailgun signs each call (HMAC-SHA256 of timestamp + token) with its
 * "webhook signing key", which is the secret here; a call older than 15 minutes is refused.
 *
 * @internal
 */
final readonly class MailgunWebhook implements WebhookAdapter
{
    private const int MAX_AGE = 900;

    public function __construct(private ?int $now = null)
    {
    }

    public function name(): string
    {
        return 'mailgun';
    }

    public function authenticate(WebhookRequest $request, string $secret): bool
    {
        $signature = $request->json()['signature'] ?? null;
        if (!is_array($signature) || !is_string($signature['timestamp'] ?? null) || !is_string($signature['token'] ?? null) || !is_string($signature['signature'] ?? null)) {
            return false;
        }
        if (abs(($this->now ?? time()) - (int) $signature['timestamp']) > self::MAX_AGE) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $signature['timestamp'].$signature['token'], $secret), $signature['signature']);
    }

    public function events(WebhookRequest $request): ?array
    {
        $data = $request->json();
        if ($data === null) {
            return null;
        }
        $event = $data['event-data'] ?? null;
        if (!is_array($event) || !is_string($event['recipient'] ?? null) || $event['recipient'] === '') {
            return [];
        }
        $type = match ($event['event'] ?? null) {
            'complained' => EventType::Complaint,
            'failed' => ($event['severity'] ?? null) === 'permanent' ? EventType::HardBounce : EventType::SoftBounce,
            default => null,
        };

        return $type === null ? [] : [new ProviderEvent($type, $event['recipient'])];
    }
}
