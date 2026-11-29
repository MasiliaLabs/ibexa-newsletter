<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Masilia\Bundle\IbexaNewsletter\Migrations\Version20261201000000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ErasureMigrationTest extends TestCase
{
    private function migration(): Version20261201000000
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());

        return new Version20261201000000($connection, new NullLogger());
    }

    public function testUpMakesTheTableOfTracesIfItIsNotThereAndHoldsNothingAboutAPerson(): void
    {
        $migration = $this->migration();
        $migration->up(new Schema());
        $sql = array_map(static fn ($query): string => $query->getStatement(), $migration->getSql());

        self::assertCount(1, $sql);
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS masilia_newsletter_erasure', $sql[0]);
        foreach (['email', 'name', 'subscriber_id', 'ip'] as $personal) {
            self::assertStringNotContainsString($personal, $sql[0]);
        }
    }

    public function testARollbackDropsNothing(): void
    {
        $migration = $this->migration();
        $migration->down(new Schema());

        self::assertSame([], $migration->getSql());
    }
}
