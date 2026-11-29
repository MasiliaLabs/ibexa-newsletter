<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * Where a campaign is: written (draft), waiting for its date (scheduled), going out (sending), gone (sent), or stopped (cancelled).
 *
 * @internal
 */
enum CampaignStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Sending = 'sending';
    case Sent = 'sent';
    case Cancelled = 'cancelled';

    /** Only a campaign that has not started can be changed. */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Scheduled;
    }

    /** A campaign that is over: nothing more happens to it. */
    public function isFinal(): bool
    {
        return $this === self::Sent || $this === self::Cancelled;
    }
}
