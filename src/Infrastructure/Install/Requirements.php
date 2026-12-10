<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Install;

use Fotokoha\Domain\Upload\MediaType;
use Fotokoha\Infrastructure\Thumbnail\ImagickRenderer;

/**
 * Looks at what the server offers. Required things block the
 * installation; optional ones only unlock extras.
 */
final readonly class Requirements
{
    private const REQUIRED_EXTENSIONS = ['pdo_mysql', 'gd', 'fileinfo', 'mbstring', 'intl', 'ctype', 'iconv'];

    public function __construct(
        private EnvFile $envFile,
        private ImagickRenderer $imagick,
        private string $projectDir,
    ) {
    }

    /**
     * @return list<Requirement>
     */
    public function check(bool $https): array
    {
        // An older PHP never gets this far: Composer's platform check
        // stops it with a message of its own. Listed for completeness.
        $requirements = [
            new Requirement('php', true, true, \PHP_VERSION),
        ];

        foreach (self::REQUIRED_EXTENSIONS as $extension) {
            $requirements[] = new Requirement('extension', \extension_loaded($extension), true, $extension);
        }

        $requirements[] = new Requirement('password_hashing', \defined('PASSWORD_ARGON2ID') || \extension_loaded('sodium'), true);
        $requirements[] = new Requirement('var_writable', is_writable($this->projectDir.'/var'), true, $this->projectDir.'/var');
        $requirements[] = new Requirement('settings_writable', $this->envFile->isWritable(), true, $this->projectDir);
        $requirements[] = new Requirement('https', $https, false);
        $requirements[] = new Requirement('imagick', ImagickRenderer::isAvailable(), false);
        $requirements[] = new Requirement('heic', $this->imagick->supports(MediaType::Heic), false);

        return $requirements;
    }

    /**
     * @param list<Requirement> $requirements
     */
    public static function allowInstallation(array $requirements): bool
    {
        foreach ($requirements as $requirement) {
            if ($requirement->blocksInstallation()) {
                return false;
            }
        }

        return true;
    }
}
