<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional;

use Doctrine\DBAL\Connection;
use Fotokoha\Infrastructure\Install\SchemaMigrator;

/**
 * For tests of the installer and the update page: a database without
 * tables, and the way back for the tests that follow.
 */
trait DropsSchema
{
    private static function dropAllTables(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');

        foreach (self::tableNames() as $table) {
            $connection->executeStatement('DROP TABLE '.$connection->quoteSingleIdentifier($table));
        }

        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * @return list<string>
     */
    private static function tableNames(): array
    {
        /** @var list<string> $names */
        $names = self::getContainer()->get(Connection::class)->fetchFirstColumn('SHOW TABLES');

        return $names;
    }

    private static function restoreSchema(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel();
        self::getContainer()->get(SchemaMigrator::class)->migrate();
        self::ensureKernelShutdown();
    }

    private static function schemaMarker(): string
    {
        return self::getContainer()->getParameter('kernel.cache_dir').'/schema-up-to-date';
    }
}
