<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Subscription;

/**
 * Where a subscriber is in the life of a subscription. It is read from what the subscriber has done, not kept apart: a person who
 * has not confirmed is pending, one who confirmed is subscribed, one who left has unsubscribed, and an address that bounced or
 * complained is rejected (it is never written to again).
 */
enum SubscriberStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Unsubscribed = 'unsubscribed';
    case Rejected = 'rejected';

    /** Whether a campaign is written to the person. */
    public function receivesCampaigns(): bool
    {
        return $this === self::Confirmed;
    }
}
