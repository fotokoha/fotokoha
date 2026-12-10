<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * German and English must say the same things: every key in both files,
 * with the same placeholders and the same number of plural forms.
 */
final class TranslationsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function domains(): iterable
    {
        yield 'messages' => ['messages'];
        yield 'validators' => ['validators'];
    }

    #[DataProvider('domains')]
    public function testBothLanguagesHaveTheSameKeys(string $domain): void
    {
        $german = self::texts($domain, 'de');
        $english = self::texts($domain, 'en');

        self::assertSame([], array_keys(array_diff_key($german, $english)), 'Missing in English.');
        self::assertSame([], array_keys(array_diff_key($english, $german)), 'Missing in German.');
    }

    #[DataProvider('domains')]
    public function testBothLanguagesUseTheSamePlaceholdersAndPluralForms(string $domain): void
    {
        $english = self::texts($domain, 'en');

        foreach (self::texts($domain, 'de') as $key => $german) {
            self::assertSame(self::placeholders($german), self::placeholders($english[$key] ?? ''), $key);
            self::assertSame(substr_count($german, '|'), substr_count($english[$key] ?? '', '|'), $key);
        }
    }

    #[DataProvider('domains')]
    public function testNoTextIsLeftEmpty(string $domain): void
    {
        foreach (['de', 'en'] as $language) {
            foreach (self::texts($domain, $language) as $key => $text) {
                self::assertNotSame('', trim($text), $language.': '.$key);
            }
        }
    }

    /**
     * @return array<string, string> texts by dotted key
     */
    private static function texts(string $domain, string $language): array
    {
        $parsed = Yaml::parseFile(\dirname(__DIR__, 3).\sprintf('/translations/%s.%s.yaml', $domain, $language));
        self::assertIsArray($parsed);

        return self::flatten($parsed);
    }

    /**
     * @param array<mixed> $tree
     *
     * @return array<string, string>
     */
    private static function flatten(array $tree, string $prefix = ''): array
    {
        $texts = [];

        foreach ($tree as $name => $value) {
            if (\is_array($value)) {
                $texts += self::flatten($value, $prefix.$name.'.');
            } else {
                self::assertIsString($value, $prefix.$name);
                $texts[$prefix.$name] = $value;
            }
        }

        return $texts;
    }

    /**
     * @return list<string>
     */
    private static function placeholders(string $text): array
    {
        preg_match_all('/%[a-z_]+%/', $text, $matches);
        $placeholders = array_values(array_unique($matches[0]));
        sort($placeholders);

        return $placeholders;
    }
}
