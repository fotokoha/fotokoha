<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Double;

use Fotokoha\Application\Port\TokenGenerator;
use Fotokoha\Domain\Event\LinkToken;

final class PredictableTokenGenerator implements TokenGenerator
{
    private int $counter = 0;

    /**
     * @var list<string>
     */
    private array $nextShortIds = [];

    public function linkToken(): LinkToken
    {
        return LinkToken::fromString(\sprintf('LinkToken%013d', ++$this->counter));
    }

    public function sessionToken(): string
    {
        return \sprintf('SessionToken%031d', ++$this->counter);
    }

    public function shortId(): string
    {
        return array_shift($this->nextShortIds) ?? \sprintf('%04x', ++$this->counter);
    }

    public function willReturnShortIds(string ...$shortIds): void
    {
        $this->nextShortIds = array_values($shortIds);
    }
}
