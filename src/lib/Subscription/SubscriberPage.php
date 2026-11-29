<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Subscription;

use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;

/**
 * One page of subscribers, and how many there are in all.
 *
 * @internal
 */
final readonly class SubscriberPage
{
    /** @param list<Subscriber> $items */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $limit,
    ) {
    }

    public function pages(): int
    {
        return max(1, (int) ceil($this->total / max(1, $this->limit)));
    }
}
