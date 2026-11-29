<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * What happens to the mails of a campaign (openings, clicks, who left, bounces, complaints), and the switch of a campaign to be measured.
 * Additive, and safe to run again.
 *
 * @internal
 */
final class Version20261203000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Newsletter: the events of the campaigns, and track on the campaigns.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'These tables are for MySQL / MariaDB.');

        if (!$this->connection->createSchemaManager()->introspectTable('masilia_newsletter_campaign')->hasColumn('track')) {
            $this->addSql('ALTER TABLE masilia_newsletter_campaign ADD track TINYINT(1) DEFAULT 0 NOT NULL');
        }
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS masilia_newsletter_event (
                id INT AUTO_INCREMENT NOT NULL,
                campaign_id INT DEFAULT NULL,
                subscriber_id INT DEFAULT NULL,
                type VARCHAR(16) NOT NULL,
                url LONGTEXT DEFAULT NULL,
                created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                INDEX IDX_NEWSLETTER_EVENT_CAMPAIGN (campaign_id, type),
                INDEX IDX_NEWSLETTER_EVENT_SUBSCRIBER (subscriber_id, type),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        // The events are the record of what happened to the mails: nothing is dropped.
    }
}
