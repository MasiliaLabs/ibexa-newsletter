<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Deliverability;

/**
 * The `deliverability` node of the configuration.
 *
 * @internal
 */
final class DeliverabilitySettings
{
    /** The secret of the webhook. */
    public string $webhookSecret;

    /**
     * @param string|null $webhookSecret The secret of the webhook; empty, or null (an environment variable that is not set): the webhook is off
     */
    public function __construct(
        ?string $webhookSecret = '',
        /** How many times an address may bounce for now, in the days below, before it is refused */
        public int $softBounceLimit = 3,
        public int $softBounceDays = 30,
    ) {
        $this->webhookSecret = $webhookSecret ?? '';
    }
}
