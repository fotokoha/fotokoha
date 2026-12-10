<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Install;

/**
 * The version of a release ZIP, from the VERSION file the release build
 * puts into the project folder. A working copy has none.
 */
final class ReleaseVersion
{
    public static function of(string $projectDir): ?string
    {
        $file = $projectDir.'/VERSION';
        $version = is_file($file) ? trim((string) file_get_contents($file)) : '';

        // It becomes a folder name, so nothing but harmless characters.
        return 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,40}\z/', $version) ? $version : null;
    }
}
