<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\System;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * The application's own log file, for webspace where the server's error
 * log is hard to get at. Warnings and worse go to var/log/fotokoha.log;
 * the System page shows the latest entries.
 *
 * The file cannot grow without end: once it is full it becomes
 * fotokoha.log.1, replacing the previous one. Writing never throws; a log
 * that cannot be written must not break the request it reports on.
 */
final class ErrorLog extends AbstractLogger
{
    public const FILE_NAME = 'fotokoha.log';

    private const MAX_BYTES = 512 * 1024;
    private const MAX_ENTRY_LENGTH = 4000;
    private const RECORDED = [
        LogLevel::EMERGENCY => true,
        LogLevel::ALERT => true,
        LogLevel::CRITICAL => true,
        LogLevel::ERROR => true,
        LogLevel::WARNING => true,
    ];

    public function __construct(private readonly string $logDir)
    {
    }

    /**
     * @param mixed[] $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if (!\is_string($level) || !isset(self::RECORDED[$level])) {
            return;
        }

        $entry = \sprintf(
            "[%s] %s: %s\n",
            gmdate('Y-m-d\TH:i:s\Z'),
            $level,
            self::singleLine(self::interpolate((string) $message, $context).self::origin($context)),
        );

        if (!is_dir($this->logDir) && !@mkdir($this->logDir, 0755, true) && !is_dir($this->logDir)) {
            return;
        }

        $path = $this->path();
        clearstatcache(true, $path);

        if (is_file($path) && filesize($path) > self::MAX_BYTES) {
            @rename($path, $path.'.1');
        }

        @file_put_contents($path, $entry, \FILE_APPEND | \LOCK_EX);
    }

    /**
     * @return list<string> the latest entries, newest first
     */
    public function latest(int $count): array
    {
        $path = $this->path();

        if ($count < 1 || !is_file($path)) {
            return [];
        }

        $lines = @file($path, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES);

        return false === $lines ? [] : array_reverse(\array_slice($lines, -$count));
    }

    public function path(): string
    {
        return $this->logDir.'/'.self::FILE_NAME;
    }

    /**
     * @param mixed[] $context
     */
    private static function interpolate(string $message, array $context): string
    {
        $replacements = [];

        foreach ($context as $key => $value) {
            if (\is_scalar($value) || $value instanceof \Stringable) {
                $replacements['{'.$key.'}'] = (string) $value;
            }
        }

        return strtr($message, $replacements);
    }

    /**
     * Where an exception came from. Symfony's own message already names
     * class and text; file and line are what is needed to find the place.
     *
     * @param mixed[] $context
     */
    private static function origin(array $context): string
    {
        $exception = $context['exception'] ?? null;

        if (!$exception instanceof \Throwable) {
            return '';
        }

        return \sprintf(' (%s at %s:%d)', $exception::class, $exception->getFile(), $exception->getLine());
    }

    /**
     * One entry is one line, whatever a message quotes from a request.
     */
    private static function singleLine(string $text): string
    {
        $text = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text) ?? '';

        return mb_strcut($text, 0, self::MAX_ENTRY_LENGTH);
    }
}
