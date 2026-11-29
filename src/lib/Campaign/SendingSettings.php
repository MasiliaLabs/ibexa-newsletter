<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * How a campaign goes out (the `sending` node of the configuration).
 *
 * @internal
 */
final readonly class SendingSettings
{
    public function __construct(
        public int $batchSize = 50,
        public int $messagesPerMinute = 120,
        public int $maxAttempts = 3,
        public int $confirmAbove = 1000,
    ) {
    }

    /** How long the next batch waits so that the pace is kept: the time that the mails of this batch would take at the pace. */
    public function delayMilliseconds(int $sent): int
    {
        if ($this->messagesPerMinute < 1 || $sent < 1) {
            return 0;
        }

        return (int) ceil($sent * 60_000 / $this->messagesPerMinute);
    }
}
