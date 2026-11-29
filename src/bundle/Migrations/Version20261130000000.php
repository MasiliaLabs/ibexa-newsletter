<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The lists, the proofs of consent, and what a subscriber needs to be told apart by status. Additive, and safe to run again: what
 * exists is left as it is, and the subscribers that were there get their list and a proof (of the date they consented, marked
 * "legacy": nobody knows what they were told).
 *
 * @internal
 */
final class Version20261130000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Newsletter: the lists, the consent records, and unsubscribed_at, rejected_at and source on the subscribers.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'These tables are for MySQL / MariaDB.');

        $table = $this->connection->createSchemaManager()->introspectTable('app_subscriber');
        if (!$table->hasColumn('unsubscribed_at')) {
            $this->addSql("ALTER TABLE app_subscriber ADD unsubscribed_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)'");
        }
        if (!$table->hasColumn('rejected_at')) {
            $this->addSql("ALTER TABLE app_subscriber ADD rejected_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)'");
        }
        if (!$table->hasColumn('source')) {
            $this->addSql("ALTER TABLE app_subscriber ADD source VARCHAR(32) NOT NULL DEFAULT 'form'");
        }

        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS masilia_newsletter_list (
                id INT AUTO_INCREMENT NOT NULL,
                identifier VARCHAR(64) NOT NULL,
                name VARCHAR(255) NOT NULL,
                description LONGTEXT DEFAULT NULL,
                created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                UNIQUE INDEX UNIQ_NEWSLETTER_LIST_IDENTIFIER (identifier),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS masilia_newsletter_consent (
                id INT AUTO_INCREMENT NOT NULL,
                subscriber_id INT NOT NULL,
                list_id VARCHAR(64) NOT NULL,
                given_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                ip VARCHAR(45) DEFAULT NULL,
                text LONGTEXT NOT NULL,
                version VARCHAR(32) NOT NULL,
                source VARCHAR(32) NOT NULL,
                INDEX IDX_NEWSLETTER_CONSENT_SUBSCRIBER (subscriber_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);

        // The lists that the subscribers already name (the name of a list is its identifier until somebody gives it a better one).
        $this->addSql('INSERT IGNORE INTO masilia_newsletter_list (identifier, name, description, created_at) SELECT DISTINCT list_id, list_id, NULL, NOW() FROM app_subscriber');
        // A proof for each subscriber that has none: the date they consented, and that nobody knows what they were told.
        $this->addSql("INSERT INTO masilia_newsletter_consent (subscriber_id, list_id, given_at, ip, text, version, source) SELECT s.id, s.list_id, s.consented_at, NULL, '', 'legacy', 'form' FROM app_subscriber s WHERE NOT EXISTS (SELECT 1 FROM masilia_newsletter_consent c WHERE c.subscriber_id = s.id)");
    }

    public function down(Schema $schema): void
    {
        // The lists and the proofs are the project's data, and a proof of consent must outlive a rollback: nothing is dropped.
    }
}
