<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;
use Masilia\IbexaNewsletter\Subscription\SubscriberFilter;
use Masilia\IbexaNewsletter\Subscription\SubscriberPage;

/**
 * What the admin reads of the subscribers: a page of them under a filter, how many there are by list and status, and all of them for
 * an export.
 *
 * @internal
 */
interface SubscriberDirectory
{
    /** @param int $page From 1 */
    public function search(SubscriberFilter $filter, int $page, int $limit): SubscriberPage;

    public function find(int $id): ?Subscriber;

    /** @return list<Subscriber> The person with this address, in every list that has them */
    public function byEmail(string $email): array;

    /**
     * @return array<string, array{total: int, pending: int, confirmed: int, unsubscribed: int, rejected: int}> By list
     */
    public function counts(): array;

    /** @return iterable<Subscriber> The oldest first, read by batches: the whole table is never in memory */
    public function each(SubscriberFilter $filter): iterable;

    /**
     * @param 'subscribed'|'unsubscribed' $what The moment to list: when the person subscribed, or when they left
     *
     * @return list<DateTimeImmutable> The moments of this list since a date (the dashboard groups them by day)
     */
    public function momentsSince(string $listId, string $what, DateTimeImmutable $since): array;

    public function remove(Subscriber $subscriber): void;
}
