<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Deliverability;

use DateTimeImmutable;
use Masilia\IbexaNewsletter\Tracking\EventType;

/**
 * What a mail provider says about an address: it bounced for good, bounced for now, or complained.
 *
 * @internal
 */
final readonly class ProviderEvent
{
    public function __construct(
        public EventType $type,
        public string $email,
        public ?DateTimeImmutable $at = null,
    ) {
    }
}
