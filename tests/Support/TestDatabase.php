<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Tests\Support;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use ReflectionClass;

/** An entity manager over SQLite in memory with the tables of the package: the queries are run, not imagined. */
final class TestDatabase
{
    public static function entityManager(): EntityManagerInterface
    {
        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/../../src/lib/Persistence/Entity'], true);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        // The constructor is public from the version 3 of the ORM; before, the manager is made by a method.
        $constructor = (new ReflectionClass(EntityManager::class))->getConstructor();
        $em = $constructor !== null && $constructor->isPublic() ? new EntityManager($connection, $config) : EntityManager::create($connection, $config);

        (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());

        return $em;
    }
}
