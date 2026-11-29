<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign\Message;

/**
 * Start a campaign (or take it up again): the people it goes to are listed, and the first batch is queued.
 *
 * @internal
 */
final readonly class SendCampaign
{
    public function __construct(public int $campaignId)
    {
    }
}
