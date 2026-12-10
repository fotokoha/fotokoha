<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure;

use Fotokoha\Infrastructure\Install\ReleaseVersion;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait {
        getCacheDir as private defaultCacheDir;
    }

    /**
     * A release keeps its cache in a folder of its own. On webspace there
     * is no console to clear the cache after an update; uploading a new
     * version must be enough to leave the old compiled container behind.
     */
    public function getCacheDir(): string
    {
        $version = ReleaseVersion::of($this->getProjectDir());

        return null === $version ? $this->defaultCacheDir() : $this->defaultCacheDir().'/'.$version;
    }
}
