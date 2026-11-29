<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Masilia\Bundle\IbexaNewsletter\Migrations\Version20261130000000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ListsAndConsentMigrationTest extends TestCase
{
    /** @param list<string> $columns */
    private function migration(array $columns): Version20261130000000
    {
        $manager = $this->createStub(AbstractSchemaManager::class);
        $manager->method('introspectTable')->willReturn(new Table('app_subscriber', array_map(static fn (string $name): Column => new Column($name, Type::getType(Types::STRING)), $columns)));
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->method('createSchemaManager')->willReturn($manager);

        return new Version20261130000000($connection, new NullLogger());
    }

    /** @return list<string> */
    private static function sql(Version20261130000000 $migration): array
    {
        $migration->up(new Schema());

        return array_map(static fn ($query): string => $query->getStatement(), $migration->getSql());
    }

    public function testATableOfTheFirstVersionGetsTheColumnsTheTablesTheListsAndTheProofs(): void
    {
        $sql = self::sql($this->migration(['id', 'email', 'list_id']));

        self::assertStringContainsString('ADD unsubscribed_at', $sql[0]);
        self::assertStringContainsString('ADD rejected_at', $sql[1]);
        self::assertStringContainsString('ADD source', $sql[2]);
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS masilia_newsletter_list', $sql[3]);
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS masilia_newsletter_consent', $sql[4]);
        self::assertStringContainsString('INSERT IGNORE INTO masilia_newsletter_list', $sql[5]);
        self::assertStringContainsString("'legacy'", $sql[6]);
        self::assertStringContainsString('WHERE NOT EXISTS', $sql[6], 'a subscriber that has a proof does not get another');
    }

    public function testATableThatHasTheColumnsOnlyGetsWhatIsMissingAndNothingIsDuplicated(): void
    {
        $sql = self::sql($this->migration(['id', 'email', 'list_id', 'unsubscribed_at', 'rejected_at', 'source']));

        self::assertCount(4, $sql);
        foreach ($sql as $statement) {
            self::assertStringNotContainsString('ALTER TABLE', $statement);
        }
        self::assertStringContainsString('IF NOT EXISTS', $sql[0]);
        self::assertStringContainsString('IF NOT EXISTS', $sql[1]);
    }

    public function testARollbackDropsNothing(): void
    {
        $migration = $this->migration(['id']);
        $migration->down(new Schema());

        self::assertSame([], $migration->getSql());
    }
}
