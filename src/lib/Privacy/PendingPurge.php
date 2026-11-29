<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Privacy;

use DateTimeImmutable;
use InvalidArgumentException;
use Masilia\IbexaNewsletter\Persistence\SubscriberDirectory;
use Masilia\IbexaNewsletter\Subscription\SubscriberFilter;
use Masilia\IbexaNewsletter\Subscription\SubscriberStatus;

/**
 * Storage limitation: a person who asked to subscribe and never confirmed is not kept for ever. The ones that are still pending after
 * a number of days are erased (with the proof of their consent), like any erasure.
 *
 * @internal
 */
final readonly class PendingPurge
{
    public function __construct(
        private SubscriberDirectory $directory,
        private SubscriberEraser $eraser,
    ) {
    }

    /**
     * @param bool $dryRun Count only: nothing is erased
     *
     * @return int How many were (or would be) erased
     */
    public function purge(int $days, ?string $list, bool $dryRun, ?DateTimeImmutable $now = null): int
    {
        if ($days < 1) {
            throw new InvalidArgumentException('A pending subscription is kept 1 day at least.');
        }
        $cutoff = ($now ?? new DateTimeImmutable())->modify(sprintf('-%d days', $days));
        $filter = new SubscriberFilter(list: $list, status: SubscriberStatus::Pending, createdBefore: $cutoff);

        $count = 0;
        foreach ($this->directory->each($filter) as $subscriber) {
            if (!$dryRun) {
                $this->eraser->erase($subscriber, SubscriberEraser::SOURCE_PURGE);
            }
            ++$count;
        }

        return $count;
    }
}
