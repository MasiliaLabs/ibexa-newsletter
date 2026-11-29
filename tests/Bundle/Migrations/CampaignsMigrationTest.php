<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Masilia\Bundle\IbexaNewsletter\Migrations\Version20261202000000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class CampaignsMigrationTest extends TestCase
{
    private function migration(): Version20261202000000
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());

        return new Version20261202000000($connection, new NullLogger());
    }

    public function testUpMakesTheTwoTablesIfTheyAreNotThereWithTheUniquePairThatKeepsTheMailToOnceAPerson(): void
    {
        $migration = $this->migration();
        $migration->up(new Schema());
        $sql = array_map(static fn ($query): string => $query->getStatement(), $migration->getSql());

        self::assertCount(2, $sql);
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS masilia_newsletter_campaign', $sql[0]);
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS masilia_newsletter_delivery', $sql[1]);
        self::assertStringContainsString('UNIQUE INDEX UNIQ_NEWSLETTER_DELIVERY (campaign_id, subscriber_id)', $sql[1]);
        self::assertStringNotContainsString('email', $sql[1], 'a delivery holds no address');
    }

    public function testARollbackDropsNothing(): void
    {
        $migration = $this->migration();
        $migration->down(new Schema());

        self::assertSame([], $migration->getSql());
    }
}
