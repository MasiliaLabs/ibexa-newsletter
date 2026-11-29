<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign\Message;

/**
 * Write to the next people of a campaign: the lines that wait, after the line $afterId.
 *
 * @internal
 */
final readonly class SendBatch
{
    public function __construct(
        public int $campaignId,
        public int $afterId = 0,
    ) {
    }
}
