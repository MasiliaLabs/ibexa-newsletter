<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Persistence;

use Masilia\IbexaNewsletter\Persistence\Entity\ConsentRecord;
use Masilia\IbexaNewsletter\Persistence\Entity\Subscriber;

/**
 * Where the proofs of consent are kept.
 *
 * @internal
 */
interface ConsentStore
{
    /** A person agreed, now: what they were told, and from where. */
    public function record(Subscriber $subscriber, string $text, string $version, ?string $ip, string $source): void;

    /** @return list<ConsentRecord> The oldest first */
    public function forSubscriber(int $subscriberId): array;

    /** @return int How many records were erased */
    public function eraseFor(int $subscriberId): int;
}
