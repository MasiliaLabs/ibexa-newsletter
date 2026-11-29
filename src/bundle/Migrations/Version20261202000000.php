<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The campaigns, and the mail of each to each person. Additive, and safe to run again.
 *
 * @internal
 */
final class Version20261202000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Newsletter: the campaigns and their deliveries.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'These tables are for MySQL / MariaDB.');

        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS masilia_newsletter_campaign (
                id INT AUTO_INCREMENT NOT NULL,
                name VARCHAR(255) NOT NULL,
                subject VARCHAR(255) NOT NULL,
                preheader VARCHAR(255) DEFAULT NULL,
                list_id VARCHAR(64) NOT NULL,
                siteaccess VARCHAR(64) NOT NULL,
                template VARCHAR(255) NOT NULL,
                intro LONGTEXT DEFAULT NULL,
                content_ids JSON NOT NULL,
                status VARCHAR(16) NOT NULL,
                scheduled_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                started_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                finished_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                updated_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
                INDEX IDX_NEWSLETTER_CAMPAIGN_STATUS (status, scheduled_at),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS masilia_newsletter_delivery (
                id INT AUTO_INCREMENT NOT NULL,
                campaign_id INT NOT NULL,
                subscriber_id INT NOT NULL,
                status VARCHAR(16) NOT NULL,
                error LONGTEXT DEFAULT NULL,
                attempts SMALLINT NOT NULL,
                sent_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)',
                UNIQUE INDEX UNIQ_NEWSLETTER_DELIVERY (campaign_id, subscriber_id),
                INDEX IDX_NEWSLETTER_DELIVERY_STATUS (campaign_id, status),
                INDEX IDX_NEWSLETTER_DELIVERY_SUBSCRIBER (subscriber_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        // A campaign is a record of what was sent to whom: nothing is dropped.
    }
}
