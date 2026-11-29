<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Subscription;

/**
 * What came of a subscription request: whether it worked, what to tell the visitor, and the HTTP status.
 *
 * @internal
 */
final readonly class SubscriptionResult
{
    public function __construct(
        public bool $success,
        public string $message,
        public int $status = 200,
    ) {
    }
}
