<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * What became of the mail to one person: waiting, being written (claimed by one worker, so that no other one writes it too), sent,
 * failed (with the reason), or skipped (the person left or was refused after the
 * campaign was prepared).
 *
 * @internal
 */
enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
