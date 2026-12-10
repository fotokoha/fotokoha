<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Install;

/**
 * Proof that whoever runs the installer has access to the files of the
 * webspace.
 *
 * An uploaded but not yet installed Fotokoha would otherwise belong to
 * whoever opens its address first: they could point it at a database and
 * a folder of their choice and make themselves admin. The code lies
 * outside the web root, so only the person who uploaded the files can
 * read it, by FTP or SSH.
 */
final readonly class InstallCode
{
    private const GROUPS = 5;
    private const GROUP_LENGTH = 4;
    // Without 0, O, 1, I and L, which are easily confused when typed off.
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private string $installCodeFile)
    {
    }

    /**
     * Creates the code on first use.
     *
     * @return bool false when the file cannot be written
     */
    public function ensure(): bool
    {
        if (null !== $this->read()) {
            return true;
        }

        $groups = [];

        for ($group = 0; $group < self::GROUPS; ++$group) {
            $part = '';

            for ($index = 0; $index < self::GROUP_LENGTH; ++$index) {
                $part .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
            }

            $groups[] = $part;
        }

        $directory = \dirname($this->installCodeFile);

        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            return false;
        }

        // "x" fails if another request was faster; its code then counts.
        $handle = @fopen($this->installCodeFile, 'x');

        if (false === $handle) {
            clearstatcache(true, $this->installCodeFile);

            return is_file($this->installCodeFile);
        }

        fwrite($handle, implode('-', $groups)."\n");
        fclose($handle);
        @chmod($this->installCodeFile, 0600);

        return true;
    }

    public function matches(#[\SensitiveParameter] string $input): bool
    {
        $code = $this->read();

        return null !== $code && hash_equals(self::normalize($code), self::normalize($input));
    }

    public function remove(): void
    {
        @unlink($this->installCodeFile);
    }

    /**
     * Where the admin finds the file, relative to the program folder.
     */
    public function location(string $projectDir): string
    {
        return str_starts_with($this->installCodeFile, $projectDir.'/')
            ? substr($this->installCodeFile, \strlen($projectDir) + 1)
            : $this->installCodeFile;
    }

    private function read(): ?string
    {
        if (!is_file($this->installCodeFile)) {
            return null;
        }

        $code = trim((string) @file_get_contents($this->installCodeFile));

        return \strlen(self::normalize($code)) === self::GROUPS * self::GROUP_LENGTH ? $code : null;
    }

    /**
     * Typed with or without dashes and spaces, in upper or lower case.
     */
    private static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }
}
