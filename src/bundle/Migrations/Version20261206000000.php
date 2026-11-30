<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A campaign no longer has a template of its own: the mail is `emails/newsletter/campaign.html.twig`, found through the design engine (a
 * design overrides it by that path). The column `template` (NOT NULL, it would make every new campaign fail) is dropped. Safe to run again.
 *
 * @internal
 */
final class Version20261206000000 extends AbstractMigration
{
    private const string TABLE = 'masilia_newsletter_campaign';

    public function getDescription(): string
    {
        return 'Newsletter: a campaign has no template of its own (drop masilia_newsletter_campaign.template).';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'This table is changed for MySQL / MariaDB.');
        $manager = $this->connection->createSchemaManager();
        $this->skipIf(!$manager->tablesExist([self::TABLE]), self::TABLE.' does not exist yet.');
        $this->skipIf(!$manager->introspectTable(self::TABLE)->hasColumn('template'), 'The campaigns have no template column (already dropped).');

        $this->addSql('ALTER TABLE '.self::TABLE.' DROP COLUMN template');
    }

    public function down(Schema $schema): void
    {
        $manager = $this->connection->createSchemaManager();
        $this->skipIf(!$manager->tablesExist([self::TABLE]), self::TABLE.' does not exist.');
        $this->skipIf($manager->introspectTable(self::TABLE)->hasColumn('template'), 'The column template exists already.');

        // Every campaign gets back the mail it has always had.
        $this->addSql('ALTER TABLE '.self::TABLE." ADD template VARCHAR(255) NOT NULL DEFAULT 'emails/newsletter/campaign.html.twig'");
    }
}
