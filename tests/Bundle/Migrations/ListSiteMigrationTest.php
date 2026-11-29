<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Masilia\Bundle\IbexaNewsletter\Migrations\Version20261204000000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ListSiteMigrationTest extends TestCase
{
    public function testUpMakesTheTableIfItIsNotThereAndDownDropsNothing(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $up = new Version20261204000000($connection, new NullLogger());
        $up->up(new Schema());
        $sql = array_map(static fn ($q): string => $q->getStatement(), $up->getSql());

        self::assertCount(1, $sql);
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS masilia_newsletter_list_site', $sql[0]);
        self::assertStringContainsString('PRIMARY KEY(siteaccess)', $sql[0], 'a siteaccess has one list');

        $down = new Version20261204000000($connection, new NullLogger());
        $down->down(new Schema());
        self::assertSame([], $down->getSql());
    }
}
