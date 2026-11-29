<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * What became of the mail to one person: waiting, sent, failed (with the reason), or skipped (the person left or was refused after the
 * campaign was prepared).
 *
 * @internal
 */
enum DeliveryStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
