<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Deliverability;

/**
 * The `deliverability` node of the configuration.
 *
 * @internal
 */
final readonly class DeliverabilitySettings
{
    public function __construct(
        /** The secret of the webhook; empty: the webhook is off */
        public string $webhookSecret = '',
        /** How many times an address may bounce for now, in the days below, before it is refused */
        public int $softBounceLimit = 3,
        public int $softBounceDays = 30,
    ) {
    }
}
