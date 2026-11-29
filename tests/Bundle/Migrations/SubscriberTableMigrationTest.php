<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Masilia\Bundle\IbexaNewsletter\Migrations\Version20261115000000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** The table of the subscribers is the one that masilia/ibexa-blocks made: the package adopts it, it does not make it twice. */
final class SubscriberTableMigrationTest extends TestCase
{
    private function migration(): Version20261115000000
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());

        return new Version20261115000000($connection, new NullLogger());
    }

    public function testTheTableIsMadeOnlyWhenItDoesNotExist(): void
    {
        $migration = $this->migration();
        $migration->up(new Schema());

        $sql = array_map(static fn ($query): string => $query->getStatement(), $migration->getSql());

        self::assertCount(1, $sql);
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS app_subscriber', $sql[0]);
    }

    public function testARollbackNeverDropsTheSubscribers(): void
    {
        $migration = $this->migration();
        $migration->down(new Schema());

        self::assertSame([], $migration->getSql());
    }
}
