<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Deliverability;

use Masilia\IbexaNewsletter\Tracking\EventType;

/**
 * The format of the package, for anything that can post JSON (a function behind a provider that has no adapter here, say):
 * `{"type": "hard_bounce" | "soft_bounce" | "complaint", "email": "…"}`, or a list of them. The call carries the signature of its body in
 * `X-Newsletter-Signature: sha256=<hex>`, made with the secret.
 *
 * @internal
 */
final class GenericWebhook implements WebhookAdapter
{
    public function name(): string
    {
        return 'generic';
    }

    public function authenticate(WebhookRequest $request, string $secret): bool
    {
        $given = $request->headers['x-newsletter-signature'] ?? '';

        return str_starts_with($given, 'sha256=') && hash_equals(hash_hmac('sha256', $request->body, $secret), substr($given, 7));
    }

    public function events(WebhookRequest $request): ?array
    {
        $data = $request->json();
        if ($data === null) {
            return null;
        }
        $items = array_is_list($data) ? $data : [$data];
        $events = [];
        foreach ($items as $item) {
            $type = is_array($item) ? match ($item['type'] ?? null) {
                'hard_bounce' => EventType::HardBounce,
                'soft_bounce' => EventType::SoftBounce,
                'complaint' => EventType::Complaint,
                default => null,
            } : null;
            if ($type !== null && is_string($item['email'] ?? null) && $item['email'] !== '') {
                $events[] = new ProviderEvent($type, $item['email']);
            }
        }

        return $events;
    }
}
