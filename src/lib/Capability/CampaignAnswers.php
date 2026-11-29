<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Capability;

use Masilia\Contracts\IbexaAi\Os\CapabilityResult;
use Masilia\IbexaNewsletter\Admin\AdminError;

/**
 * What the capabilities of the campaigns have in common: a refusal of the admin services becomes an answer the assistant can read
 * (the message, and the fields that are wrong), and the arguments are read the way the schema says.
 *
 * @internal
 */
final class CampaignAnswers
{
    public static function refused(AdminError $e): CapabilityResult
    {
        $fields = array_map(static fn (array $p): string => $p['path'].': '.$p['message'], $e->problems);

        return CapabilityResult::error(trim($e->getMessage().' '.implode(' ', $fields)), ['code' => $e->errorCode, 'problems' => $e->problems]);
    }

    /** @param array<string, mixed> $arguments */
    public static function id(array $arguments, string $key = 'campaign'): int
    {
        return is_int($arguments[$key] ?? null) ? $arguments[$key] : (is_string($arguments[$key] ?? null) && ctype_digit($arguments[$key]) ? (int) $arguments[$key] : 0);
    }
}
