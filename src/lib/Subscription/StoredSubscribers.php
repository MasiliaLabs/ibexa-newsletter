<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Subscription;

use Masilia\Contracts\IbexaNewsletter\Subscribers;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Persistence\SubscriberStore;

/**
 * {@see Subscribers} read from the store of the newsletter.
 *
 * @internal
 */
final readonly class StoredSubscribers implements Subscribers
{
    public function __construct(private SubscriberStore $store)
    {
    }

    public function count(?string $list = null): int
    {
        return $this->store->count($list);
    }

    public function latest(int $limit, ?string $list = null): array
    {
        return array_map(static fn (Subscriber $subscriber): array => [
            'email' => $subscriber->getEmail(),
            'list' => $subscriber->getListId(),
            'name' => $subscriber->getName(),
            'confirmed' => $subscriber->isConfirmed(),
            'active' => $subscriber->isActive(),
            'subscribed_at' => $subscriber->getCreatedAt()->format(\DATE_ATOM),
        ], $this->store->latest($limit, $list));
    }
}
