<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tracking;

/**
 * What can happen to a mail of a campaign after it left: it was opened, a link in it was followed, the person left from it, or the
 * address bounced (for good, or for now) or complained.
 *
 * @internal
 */
enum EventType: string
{
    case Open = 'open';
    case Click = 'click';
    case Unsubscribe = 'unsubscribe';
    case HardBounce = 'hard_bounce';
    case SoftBounce = 'soft_bounce';
    case Complaint = 'complaint';
}
