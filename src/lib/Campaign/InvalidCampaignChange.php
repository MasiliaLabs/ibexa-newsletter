<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use LogicException;

/**
 * A change that the state of the campaign does not allow (editing one that is going out, sending one that is cancelled).
 *
 * @internal
 */
final class InvalidCampaignChange extends LogicException
{
    public static function from(CampaignStatus $status, string $action): self
    {
        return new self(sprintf('A campaign that is %s cannot be %s.', $status->value, $action));
    }
}
