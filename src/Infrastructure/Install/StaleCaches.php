<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Install;

/**
 * Every release has a cache folder named after its version. After an
 * update the folders of earlier versions are of no use any more.
 */
final readonly class StaleCaches
{
    public function __construct(
        private string $projectDir,
        private string $cacheDir,
    ) {
    }

    /**
     * @return int number of removed folders
     */
    public function remove(): int
    {
        $version = ReleaseVersion::of($this->projectDir);

        // Only in a release, and only when the cache really lies where a
        // release keeps it. A working copy has one cache folder and
        // nothing beside it that would be ours to delete.
        if (null === $version || basename($this->cacheDir) !== $version) {
            return 0;
        }

        $siblings = glob(\dirname($this->cacheDir).'/*', \GLOB_ONLYDIR);
        $removed = 0;

        foreach (false === $siblings ? [] : $siblings as $folder) {
            if (basename($folder) !== $version && null !== self::versionNamed($folder)) {
                self::delete($folder);
                ++$removed;
            }
        }

        return $removed;
    }

    private static function delete(string $folder): void
    {
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var \SplFileInfo $entry */
        foreach ($entries as $entry) {
            $entry->isDir() && !$entry->isLink() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
        }

        @rmdir($folder);
    }

    /**
     * A cache folder of a release holds the compiled container.
     */
    private static function versionNamed(string $folder): ?string
    {
        $containers = glob($folder.'/*Container.php');

        return false === $containers || [] === $containers ? null : basename($folder);
    }
}
