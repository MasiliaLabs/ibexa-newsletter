<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Privacy;

use Masilia\IbexaNewsletter\Privacy\IpAnonymizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IpAnonymizerTest extends TestCase
{
    /** @return iterable<string, array{0: ?string, 1: ?string}> */
    public static function addresses(): iterable
    {
        yield 'ipv4' => ['203.0.113.77', '203.0.113.0'];
        yield 'ipv6 keeps the first 48 bits' => ['2001:db8:abcd:1234:5678:9abc:def0:1234', '2001:db8:abcd::'];
        yield 'ipv6 loopback' => ['::1', '::'];
        yield 'nothing' => [null, null];
        yield 'empty' => ['', null];
        yield 'not an address' => ['not-an-ip', null];
    }

    #[DataProvider('addresses')]
    public function testTheAddressIsMadeTooCoarseToPointAtAPerson(?string $ip, ?string $expected): void
    {
        self::assertSame($expected, IpAnonymizer::anonymize($ip));
    }
}
