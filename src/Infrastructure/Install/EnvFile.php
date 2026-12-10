<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Install;

/**
 * The file the installation keeps its settings and secrets in:
 * `.env.local` in the project folder. Symfony reads it on every request,
 * so a change takes effect with the next one.
 *
 * Values are written in single quotes, which the format reads literally.
 */
final readonly class EnvFile
{
    public function __construct(private string $envFile)
    {
    }

    public function exists(): bool
    {
        return is_file($this->envFile);
    }

    public function isWritable(): bool
    {
        return $this->exists() ? is_writable($this->envFile) : is_writable(\dirname($this->envFile));
    }

    /**
     * Sets the given variables and leaves every other line as it is.
     *
     * @param array<string, string> $values
     */
    public function write(array $values): void
    {
        $lines = $this->exists() ? file($this->envFile, \FILE_IGNORE_NEW_LINES) : [];

        if (false === $lines) {
            throw new \RuntimeException('Could not read the settings file.');
        }

        foreach ($values as $name => $value) {
            $line = self::line($name, $value);
            $replaced = false;

            foreach ($lines as $index => $existing) {
                if (str_starts_with($existing, $name.'=')) {
                    $lines[$index] = $line;
                    $replaced = true;
                }
            }

            if (!$replaced) {
                $lines[] = $line;
            }
        }

        // Written beside the target and renamed, so a request never reads
        // half a file. Only the owner may read it: it holds passwords.
        $temporary = $this->envFile.'.'.bin2hex(random_bytes(6)).'.tmp';

        if (false === @file_put_contents($temporary, implode("\n", $lines)."\n")
            || !@chmod($temporary, 0600)
            || !@rename($temporary, $this->envFile)
        ) {
            @unlink($temporary);

            throw new \RuntimeException('Could not write the settings file.');
        }

        clearstatcache(true, $this->envFile);
    }

    public static function canHold(string $value): bool
    {
        return 1 !== preg_match('/[\'\x00-\x1F\x7F]/', $value);
    }

    private static function line(string $name, string $value): string
    {
        if (1 !== preg_match('/^[A-Z][A-Z0-9_]*\z/', $name)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a variable name.', $name));
        }

        if (!self::canHold($value)) {
            throw new \InvalidArgumentException(\sprintf('The value of %s contains a quote or a control character.', $name));
        }

        return \sprintf("%s='%s'", $name, $value);
    }
}
