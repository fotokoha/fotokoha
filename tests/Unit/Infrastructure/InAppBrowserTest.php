<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Infrastructure;

use Fotokoha\Infrastructure\Http\Uploader\InAppBrowser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InAppBrowserTest extends TestCase
{
    #[DataProvider('userAgents')]
    public function testItRecognisesBrowsersBuiltIntoApps(bool $expected, ?string $userAgent): void
    {
        self::assertSame($expected, InAppBrowser::isLikely($userAgent));
    }

    /**
     * @return iterable<string, array{bool, ?string}>
     */
    public static function userAgents(): iterable
    {
        yield 'none' => [false, null];
        yield 'Chrome on Android' => [false, 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36'];
        yield 'Safari on iPhone' => [false, 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'];
        yield 'WhatsApp' => [true, 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 WhatsApp/24.20.79'];
        yield 'Instagram' => [true, 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Instagram 350.0.0'];
        yield 'Android WebView' => [true, 'Mozilla/5.0 (Linux; Android 14; Pixel 8 Build/AP2A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/130.0.0.0 Mobile Safari/537.36'];
    }
}
