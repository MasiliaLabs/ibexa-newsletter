<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Deliverability;

use Masilia\IbexaNewsletter\Tracking\EventType;

/**
 * Postmark: the Bounce and Spam complaint webhooks, at /newsletter/webhook/postmark?token=<secret>.
 *
 * @internal
 */
final class PostmarkWebhook extends SharedTokenWebhooks
{
    public function name(): string
    {
        return 'postmark';
    }

    public function events(WebhookRequest $request): ?array
    {
        $data = $request->json();
        if ($data === null) {
            return null;
        }
        $email = $data['Email'] ?? null;
        if (!is_string($email) || $email === '') {
            return [];
        }
        $type = match ($data['RecordType'] ?? null) {
            'SpamComplaint' => EventType::Complaint,
            'Bounce' => match ($data['Type'] ?? null) {
                'HardBounce', 'BadEmailAddress', 'ManuallyDeactivated' => EventType::HardBounce,
                'SpamNotification' => EventType::Complaint,
                default => EventType::SoftBounce,
            },
            default => null,
        };

        return $type === null ? [] : [new ProviderEvent($type, $email)];
    }
}
