<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The trace of an erasure: the list, the date and the way, and nothing about the person. Additive, and safe to run again.
 *
 * @internal
 */
final class Version20261201000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Newsletter: the traces of erasures (masilia_newsletter_erasure).';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'These tables are for MySQL / MariaDB.');

        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS masilia_newsletter_erasure (
                id INT AUTO_INCREMENT NOT NULL,
                list_id VARCHAR(64) NOT NULL,
                source VARCHAR(32) NOT NULL,
                erased_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        // The traces are the proof that erasures were made: nothing is dropped.
    }
}
