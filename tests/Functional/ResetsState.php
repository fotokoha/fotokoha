<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional;

use Doctrine\DBAL\Connection;

/**
 * Gives every functional test empty tables and no remembered login attempts.
 */
trait ResetsState
{
    private static function resetDatabaseAndLimiters(): void
    {
        $connection = self::getContainer()->get(Connection::class);

        foreach (['uploaded_files', 'pending_uploads', 'uploader_sessions', 'events', 'admin_users', 'app_state'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }

        self::getContainer()->get('cache.rate_limiter')->clear();
    }
}
