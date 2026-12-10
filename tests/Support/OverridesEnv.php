<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Support;

use PHPUnit\Framework\Attributes\After;

/**
 * Changes environment variables for one test. The kernel reads them when
 * it boots, so set them before creating the client.
 */
trait OverridesEnv
{
    /** @var array<string, string> */
    private array $originalEnv = [];

    private function setEnv(string $name, string $value): void
    {
        $this->originalEnv[$name] ??= \is_string($_SERVER[$name] ?? null) ? $_SERVER[$name] : '';
        $_SERVER[$name] = $_ENV[$name] = $value;
    }

    #[After]
    protected function restoreEnv(): void
    {
        foreach ($this->originalEnv as $name => $value) {
            $_SERVER[$name] = $_ENV[$name] = $value;
        }

        $this->originalEnv = [];
    }
}
