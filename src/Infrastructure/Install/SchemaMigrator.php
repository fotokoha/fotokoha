<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Install;

use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Runs database migrations without a console: from the installer and,
 * after an update, from the update page.
 *
 * Whether the schema is current is remembered in a file in the cache
 * folder. Every release has its own cache folder, so the question is
 * asked again exactly when a new version has been uploaded.
 */
final readonly class SchemaMigrator
{
    public function __construct(
        #[Autowire(service: 'doctrine.migrations.dependency_factory')]
        private DependencyFactory $migrations,
        private string $cacheDir,
    ) {
    }

    public function isUpToDate(): bool
    {
        if (is_file($this->marker())) {
            return true;
        }

        if ($this->pendingCount() > 0) {
            return false;
        }

        $this->remember();

        return true;
    }

    public function pendingCount(): int
    {
        $this->migrations->getMetadataStorage()->ensureInitialized();

        return \count($this->migrations->getMigrationStatusCalculator()->getNewMigrations());
    }

    /**
     * @return int number of migrations that were run
     */
    public function migrate(): int
    {
        $pending = $this->pendingCount();

        if ($pending > 0) {
            $latest = $this->migrations->getVersionAliasResolver()->resolveVersionAlias('latest');
            $plan = $this->migrations->getMigrationPlanCalculator()->getPlanUntilVersion($latest);

            $this->migrations->getMigrator()->migrate($plan, (new MigratorConfiguration())->setAllOrNothing(false));

            // MySQL and MariaDB commit on every schema statement by
            // themselves, so the transaction Doctrine opened around a
            // migration is gone before it could be committed, and the
            // connection still believes to be inside one. On the console
            // the process ends here. A request goes on (the installer
            // creates the first account), so the connection starts afresh.
            $this->migrations->getConnection()->close();
        }

        $this->remember();

        return $pending;
    }

    private function remember(): void
    {
        @touch($this->marker());
    }

    private function marker(): string
    {
        return $this->cacheDir.'/schema-up-to-date';
    }
}
