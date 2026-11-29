<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Subscription;

/**
 * Which subscribers the admin asks for: of a list, in a status, whose address or name contains a text. Nothing given is no limit.
 *
 * @internal
 */
final readonly class SubscriberFilter
{
    public function __construct(
        public ?string $list = null,
        public ?SubscriberStatus $status = null,
        public ?string $query = null,
    ) {
    }
}
