<?php

declare(strict_types=1);

namespace Masilia\Bundle\IbexaNewsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The table of the subscribers takes the name of the package: `app_subscriber` (the name it had in the application it came from) becomes
 * `masilia_newsletter_subscriber`, like the other tables of the newsletter. A rename: the rows, the indexes and the numbers of the people
 * are the same. Safe to run again; it does nothing when the table is already named so, and it stops, touching nothing, when both exist.
 *
 * @internal
 */
final class Version20261205000000 extends AbstractMigration
{
    private const string OLD = 'app_subscriber';
    private const string NEW = 'masilia_newsletter_subscriber';

    public function getDescription(): string
    {
        return 'Newsletter: rename app_subscriber to masilia_newsletter_subscriber.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf($this->connection->getDatabasePlatform()->getName() !== 'mysql', 'This table is renamed for MySQL / MariaDB.');
        $manager = $this->connection->createSchemaManager();
        $old = $manager->tablesExist([self::OLD]);
        $new = $manager->tablesExist([self::NEW]);

        $this->abortIf($old && $new, sprintf('Both %s and %s exist: nothing was renamed, so no subscriber is lost. Merge or drop one of them, then run this again.', self::OLD, self::NEW));
        $this->skipIf(!$old, sprintf('%s does not exist (the table is already named %s, or the newsletter has no subscribers table yet).', self::OLD, self::NEW));

        $this->addSql(sprintf('RENAME TABLE %s TO %s', self::OLD, self::NEW));
    }

    public function down(Schema $schema): void
    {
        $manager = $this->connection->createSchemaManager();
        $old = $manager->tablesExist([self::OLD]);
        $new = $manager->tablesExist([self::NEW]);

        $this->abortIf($old && $new, sprintf('Both %s and %s exist: nothing was renamed back.', self::OLD, self::NEW));
        $this->skipIf(!$new, sprintf('%s does not exist: nothing to rename back.', self::NEW));

        // Only the name goes back: the subscribers are the project's data and are never dropped.
        $this->addSql(sprintf('RENAME TABLE %s TO %s', self::NEW, self::OLD));
    }
}
