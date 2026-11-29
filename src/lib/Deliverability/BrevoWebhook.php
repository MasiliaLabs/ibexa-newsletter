<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Deliverability;

use Masilia\IbexaNewsletter\Tracking\EventType;

/**
 * Brevo (Sendinblue): the transactional webhook, at /newsletter/webhook/brevo?token=<secret>.
 *
 * @internal
 */
final class BrevoWebhook extends SharedTokenWebhooks
{
    public function name(): string
    {
        return 'brevo';
    }

    public function events(WebhookRequest $request): ?array
    {
        $data = $request->json();
        if ($data === null) {
            return null;
        }
        $email = $data['email'] ?? null;
        $type = match ($data['event'] ?? null) {
            'hard_bounce', 'invalid_email', 'blocked' => EventType::HardBounce,
            'soft_bounce', 'deferred' => EventType::SoftBounce,
            'spam' => EventType::Complaint,
            default => null,
        };

        return $type === null || !is_string($email) || $email === '' ? [] : [new ProviderEvent($type, $email)];
    }
}
