<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * What a batch did: how many mails went out, failed, or were skipped, and whether there is more to do (and where to go on from).
 *
 * @internal
 */
final readonly class BatchOutcome
{
    public function __construct(
        public int $sent = 0,
        public int $failed = 0,
        public int $skipped = 0,
        public bool $more = false,
        public int $lastId = 0,
    ) {
    }
}
