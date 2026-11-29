<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The list of each siteaccess, as chosen in the admin (it comes before the `list_id` setting). Additive, and safe to run again.
 *
 * @internal
 */
final class Version20261204000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Newsletter: the links between the siteaccesses and their lists (masilia_newsletter_list_site).';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'These tables are for MySQL / MariaDB.');

        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS masilia_newsletter_list_site (
                siteaccess VARCHAR(64) NOT NULL,
                list_id VARCHAR(64) NOT NULL,
                INDEX IDX_NEWSLETTER_LIST_SITE_LIST (list_id),
                PRIMARY KEY(siteaccess)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        // The links are the project's choice of which site has which list: nothing is dropped.
    }
}
