<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Privacy;

/**
 * An address of a visitor, made too coarse to point at a person: the last byte of an IPv4 address, and everything after the first
 * 48 bits of an IPv6 one, are zero. What is kept is enough to say where a consent was given from, not who gave it.
 *
 * @internal
 */
final class IpAnonymizer
{
    public static function anonymize(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return null;
        }
        if (strlen($packed) === 4) {
            $packed[3] = "\0";
        } else {
            $packed = substr($packed, 0, 6).str_repeat("\0", 10);
        }

        $text = inet_ntop($packed);

        return $text === false ? null : $text;
    }
}
