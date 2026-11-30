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
use Doctrine\Migrations\Exception\SkipMigration;
use Masilia\Bundle\IbexaNewsletter\Migrations\Version20261206000000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** A campaign has no template of its own: the column goes, once, and comes back (with the default) on a rollback. */
final class CampaignTemplateColumnMigrationTest extends TestCase
{
    /** @param list<string> $columns The columns of the table of the campaigns; null: the table does not exist */
    private function migration(?array $columns): Version20261206000000
    {
        $manager = $this->createStub(AbstractSchemaManager::class);
        $manager->method('tablesExist')->willReturn($columns !== null);
        $manager->method('introspectTable')->willReturn(new Table('masilia_newsletter_campaign', array_map(static fn (string $name): Column => new Column($name, Type::getType(Types::STRING)), $columns ?? [])));
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $connection->method('createSchemaManager')->willReturn($manager);

        return new Version20261206000000($connection, new NullLogger());
    }

    /** @return list<string> */
    private static function sql(Version20261206000000 $migration): array
    {
        return array_map(static fn ($query): string => $query->getStatement(), $migration->getSql());
    }

    public function testTheColumnIsDropped(): void
    {
        $migration = $this->migration(['id', 'name', 'template']);
        $migration->up(new Schema());

        self::assertSame(['ALTER TABLE masilia_newsletter_campaign DROP COLUMN template'], self::sql($migration));
    }

    public function testAColumnThatIsAlreadyGoneIsLeftAlone(): void
    {
        $this->expectException(SkipMigration::class);

        $this->migration(['id', 'name'])->up(new Schema());
    }

    public function testWithoutTheTableThereIsNothingToDo(): void
    {
        $this->expectException(SkipMigration::class);

        $this->migration(null)->up(new Schema());
    }

    public function testARollbackGivesTheColumnBackWithTheMailItAlwaysHad(): void
    {
        $migration = $this->migration(['id', 'name']);
        $migration->down(new Schema());

        self::assertStringContainsString("ADD template VARCHAR(255) NOT NULL DEFAULT 'emails/newsletter/campaign.html.twig'", self::sql($migration)[0]);
    }
}
