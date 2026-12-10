<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Support;

use Symfony\Component\Filesystem\Filesystem;

/**
 * An empty folder below the project's .tmp/ for one test.
 */
final class TemporaryFolder
{
    public static function fresh(string $name): string
    {
        $path = \dirname(__DIR__, 2).'/.tmp/test/'.$name;
        $filesystem = new Filesystem();
        $filesystem->remove($path);
        $filesystem->mkdir($path);

        return $path;
    }
}
