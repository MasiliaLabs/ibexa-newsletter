<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Bundle\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Exception\AbortMigration;
use Doctrine\Migrations\Exception\SkipMigration;
use Masilia\Bundle\IbexaNewsletter\Migrations\Version20261205000000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** The table of the subscribers is renamed, never copied or emptied, and the migration can be run again. */
final class SubscriberTableRenameMigrationTest extends TestCase
{
    /** @param list<string> $existing The tables that exist */
    private function migration(array $existing): Version20261205000000
    {
        $manager = $this->createStub(AbstractSchemaManager::class);
        $manager->method('tablesExist')->willReturnCallback(static fn (array $names): bool => [] === array_diff($names, $existing));
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->method('createSchemaManager')->willReturn($manager);

        return new Version20261205000000($connection, new NullLogger());
    }

    /** @return list<string> */
    private static function sql(Version20261205000000 $migration): array
    {
        return array_map(static fn ($query): string => $query->getStatement(), $migration->getSql());
    }

    public function testTheOldTableIsRenamedAndNothingElseIsDone(): void
    {
        $migration = $this->migration(['app_subscriber']);
        $migration->up(new Schema());

        self::assertSame(['RENAME TABLE app_subscriber TO masilia_newsletter_subscriber'], self::sql($migration));
    }

    public function testATableThatIsAlreadyRenamedIsLeftAlone(): void
    {
        $this->expectException(SkipMigration::class);

        $this->migration(['masilia_newsletter_subscriber'])->up(new Schema());
    }

    public function testWithoutAnyTableThereIsNothingToRename(): void
    {
        $this->expectException(SkipMigration::class);

        $this->migration([])->up(new Schema());
    }

    public function testWhenBothTablesExistNothingIsTouched(): void
    {
        $this->expectException(AbortMigration::class);

        $this->migration(['app_subscriber', 'masilia_newsletter_subscriber'])->up(new Schema());
    }

    public function testARollbackGivesTheOldNameBackAndDropsNothing(): void
    {
        $migration = $this->migration(['masilia_newsletter_subscriber']);
        $migration->down(new Schema());

        self::assertSame(['RENAME TABLE masilia_newsletter_subscriber TO app_subscriber'], self::sql($migration));
    }
}
