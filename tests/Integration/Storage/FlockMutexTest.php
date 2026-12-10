<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Storage;

use Fotokoha\Infrastructure\System\FlockMutex;
use Fotokoha\Tests\Support\TemporaryFolder;
use PHPUnit\Framework\TestCase;

final class FlockMutexTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = TemporaryFolder::fresh('locks');
    }

    public function testTheWorkRunsAndItsResultComesBack(): void
    {
        $mutex = new FlockMutex($this->folder.'/locks');

        $value = random_int(1, 1000);

        self::assertSame($value, $mutex->synchronized('event-1', static fn (): int => $value));
    }

    public function testTheLockIsHeldDuringTheWorkAndFreeAfterwards(): void
    {
        $mutex = new FlockMutex($this->folder.'/locks');
        $lockFile = $this->folder.'/locks/'.hash('sha256', 'event-1').'.lock';

        $heldMeanwhile = $mutex->synchronized('event-1', static fn (): bool => !self::canLock($lockFile));

        self::assertTrue($heldMeanwhile);
        self::assertTrue(self::canLock($lockFile));
    }

    public function testTheLockIsReleasedWhenTheWorkFails(): void
    {
        $mutex = new FlockMutex($this->folder.'/locks');

        try {
            $mutex->synchronized('event-1', static fn () => throw new \DomainException('failed'));
        } catch (\DomainException) {
        }

        self::assertTrue(self::canLock($this->folder.'/locks/'.hash('sha256', 'event-1').'.lock'));
    }

    public function testAKeyCannotNameAPath(): void
    {
        $mutex = new FlockMutex($this->folder.'/locks');
        $mutex->synchronized('../../escape', static fn (): bool => true);

        self::assertSame([hash('sha256', '../../escape').'.lock'], array_values(array_diff((array) scandir($this->folder.'/locks'), ['.', '..'])));
    }

    private static function canLock(string $path): bool
    {
        $file = fopen($path, 'c');
        \assert(false !== $file);
        $locked = flock($file, \LOCK_EX | \LOCK_NB);

        if ($locked) {
            flock($file, \LOCK_UN);
        }

        fclose($file);

        return $locked;
    }
}
