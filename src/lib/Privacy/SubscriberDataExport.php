<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Privacy;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Persistence\ConsentStore;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;

/**
 * The right of access: everything that is kept about a subscriber, as data that can be given to them. The confirmation token is not in
 * it (it is a secret of the mails, not information about the person).
 *
 * @internal
 */
final readonly class SubscriberDataExport
{
    public function __construct(private ConsentStore $consents)
    {
    }

    /**
     * @return array{generated_at: string, subscriber: array<string, mixed>, consents: list<array<string, mixed>>}
     */
    public function for(Subscriber $subscriber): array
    {
        $consents = [];
        foreach ($this->consents->forSubscriber((int) $subscriber->getId()) as $record) {
            $consents[] = [
                'given_at' => $record->getGivenAt()->format(DATE_ATOM),
                'list' => $record->getListId(),
                'ip' => $record->getIp(),
                'text' => $record->getText(),
                'version' => $record->getVersion(),
                'source' => $record->getSource(),
            ];
        }

        return [
            'generated_at' => (new DateTimeImmutable())->format(DATE_ATOM),
            'subscriber' => [
                'email' => $subscriber->getEmail(),
                'name' => $subscriber->getName(),
                'list' => $subscriber->getListId(),
                'status' => $subscriber->getStatus()->value,
                'source' => $subscriber->getSource(),
                'subscribed_at' => $subscriber->getCreatedAt()->format(DATE_ATOM),
                'consented_at' => $subscriber->getConsentedAt()->format(DATE_ATOM),
                'unsubscribed_at' => $subscriber->getUnsubscribedAt()?->format(DATE_ATOM),
                'rejected_at' => $subscriber->getRejectedAt()?->format(DATE_ATOM),
            ],
            'consents' => $consents,
        ];
    }
}
