<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Subscription;

use DateTimeImmutable;

/**
 * Which subscribers the admin asks for: of a list, in a status, whose address or name contains a text, subscribed before a date. Nothing
 * given is no limit.
 *
 * @internal
 */
final readonly class SubscriberFilter
{
    /** @param list<string>|null $lists Only these lists, whatever else is asked (the lists a role covers); null: no limit */
    public function __construct(
        public ?string $list = null,
        public ?SubscriberStatus $status = null,
        public ?string $query = null,
        public ?DateTimeImmutable $createdBefore = null,
        public ?array $lists = null,
    ) {
    }
}
