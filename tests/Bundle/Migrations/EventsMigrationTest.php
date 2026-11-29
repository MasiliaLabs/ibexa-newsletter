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
use Masilia\Bundle\IbexaNewsletter\Migrations\Version20261203000000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class EventsMigrationTest extends TestCase
{
    /** @param list<string> $columns */
    private function migration(array $columns): Version20261203000000
    {
        $manager = $this->createStub(AbstractSchemaManager::class);
        $manager->method('introspectTable')->willReturn(new Table('masilia_newsletter_campaign', array_map(static fn (string $c): Column => new Column($c, Type::getType(Types::STRING)), $columns)));
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->method('createSchemaManager')->willReturn($manager);

        return new Version20261203000000($connection, new NullLogger());
    }

    /** @return list<string> */
    private static function sql(Version20261203000000 $migration): array
    {
        $migration->up(new Schema());

        return array_map(static fn ($q): string => $q->getStatement(), $migration->getSql());
    }

    public function testAnOlderTableGetsTheColumnAndTheEventsTableAndTheEventsHoldNoAddress(): void
    {
        $sql = self::sql($this->migration(['id', 'name']));

        self::assertCount(2, $sql);
        self::assertStringContainsString('ADD track', $sql[0]);
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS masilia_newsletter_event', $sql[1]);
        self::assertStringNotContainsString('email', $sql[1]);
    }

    public function testATableThatHasTheColumnOnlyGetsWhatIsMissing(): void
    {
        self::assertCount(1, self::sql($this->migration(['id', 'track'])));
    }

    public function testARollbackDropsNothing(): void
    {
        $migration = $this->migration([]);
        $migration->down(new Schema());

        self::assertSame([], $migration->getSql());
    }
}
