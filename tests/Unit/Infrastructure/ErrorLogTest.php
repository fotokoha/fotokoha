<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Infrastructure;

use Fotokoha\Infrastructure\System\ErrorLog;
use Fotokoha\Tests\Support\TemporaryFolder;
use PHPUnit\Framework\TestCase;

final class ErrorLogTest extends TestCase
{
    private string $folder;
    private ErrorLog $log;

    protected function setUp(): void
    {
        $this->folder = TemporaryFolder::fresh('log');
        $this->log = new ErrorLog($this->folder);
    }

    public function testNothingRecordedMeansNoFileAndNoEntries(): void
    {
        self::assertSame([], $this->log->latest(20));
        self::assertFileDoesNotExist($this->log->path());
    }

    public function testWarningsAndErrorsAreRecordedNewestFirst(): void
    {
        $this->log->info('Somebody logged in.');
        $this->log->notice('A page was not found.');
        $this->log->warning('The disk is nearly full.');
        $this->log->error('The digest could not be sent: {message}', ['message' => 'Connection refused']);

        $entries = $this->log->latest(20);

        self::assertCount(2, $entries);
        self::assertMatchesRegularExpression('/^\[\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\] error: The digest could not be sent: Connection refused$/', $entries[0]);
        self::assertStringEndsWith('warning: The disk is nearly full.', $entries[1]);
        self::assertSame([$entries[0]], $this->log->latest(1));
    }

    public function testAnExceptionIsRecordedWithItsOrigin(): void
    {
        $this->log->critical('Uncaught PHP Exception', ['exception' => new \RuntimeException('boom')]);

        self::assertStringContainsString('(RuntimeException at '.__FILE__.':', $this->log->latest(1)[0]);
    }

    public function testAnEntryIsAlwaysOneLine(): void
    {
        $this->log->error("first\nsecond\r\n[2026-01-01T00:00:00Z] error: forged {what}", ['what' => "x\ny"]);

        self::assertCount(1, $this->log->latest(20));
        self::assertStringContainsString('first second [2026-01-01T00:00:00Z] error: forged x y', $this->log->latest(1)[0]);
    }

    public function testAFullFileIsSetAsideSoTheLogCannotGrowWithoutEnd(): void
    {
        file_put_contents($this->log->path(), str_repeat("old entry\n", 60000));

        $this->log->error('new entry');

        self::assertFileExists($this->log->path().'.1');
        self::assertCount(1, $this->log->latest(20));
        self::assertLessThan(1000, filesize($this->log->path()));
    }

    public function testAFolderThatCannotBeCreatedDoesNotBreakTheRequest(): void
    {
        file_put_contents($this->folder.'/blocked', '');
        $log = new ErrorLog($this->folder.'/blocked/log');

        $log->error('lost');

        self::assertSame([], $log->latest(20));
    }
}
