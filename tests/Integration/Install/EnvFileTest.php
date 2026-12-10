<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Install;

use Fotokoha\Infrastructure\Install\EnvFile;
use Fotokoha\Infrastructure\Install\ReleaseVersion;
use Fotokoha\Tests\Support\TemporaryFolder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

final class EnvFileTest extends TestCase
{
    private string $folder;
    private EnvFile $file;

    protected function setUp(): void
    {
        $this->folder = TemporaryFolder::fresh('env');
        $this->file = new EnvFile($this->folder.'/.env.local');
    }

    public function testWritesWhatSymfonyReadsBackUnchanged(): void
    {
        self::assertFalse($this->file->exists());
        self::assertTrue($this->file->isWritable());

        $values = [
            'DATABASE_URL' => 'mysql://user:p%40ss%24%5C%22%20%23word@localhost:3306/db?charset=utf8mb4',
            'STORAGE_DIR' => '/www/htdocs/w0123/foto koha/files',
            'MAILER_FROM' => 'fotos@verein.example',
            'EMPTY' => '',
            'TRICKY' => 'a $HOME ${X} \n \\ "quoted" #no comment',
        ];
        $this->file->write($values);

        self::assertTrue($this->file->exists());
        self::assertSame($values, (new Dotenv())->parse((string) file_get_contents($this->folder.'/.env.local')));
        self::assertSame('0600', substr(\sprintf('%o', fileperms($this->folder.'/.env.local')), -4));
        self::assertSame(['.env.local'], array_values(array_diff((array) scandir($this->folder), ['.', '..'])), 'No temporary file stays behind.');
    }

    public function testChangesOnlyTheGivenVariables(): void
    {
        file_put_contents($this->folder.'/.env.local', "# by hand\nAPP_INSTALLED='0'\nOTHER=kept\n");

        $this->file->write(['APP_INSTALLED' => '1', 'NEW_ONE' => 'x']);

        self::assertSame("# by hand\nAPP_INSTALLED='1'\nOTHER=kept\nNEW_ONE='x'\n", file_get_contents($this->folder.'/.env.local'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unwritable(): iterable
    {
        yield 'quote in value' => ['NAME', "it's"];
        yield 'line break in value' => ['NAME', "a\nINJECTED=1"];
        yield 'lower-case name' => ['name', 'x'];
        yield 'name with line break' => ["A\nB", 'x'];
    }

    #[DataProvider('unwritable')]
    public function testRefusesWhatWouldBreakTheFile(string $name, string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->file->write([$name => $value]);
    }

    public function testAReleaseKnowsItsVersionAndAWorkingCopyHasNone(): void
    {
        self::assertNull(ReleaseVersion::of($this->folder));

        file_put_contents($this->folder.'/VERSION', "1.2.0-beta.1\n");
        self::assertSame('1.2.0-beta.1', ReleaseVersion::of($this->folder));

        file_put_contents($this->folder.'/VERSION', "../../etc\n");
        self::assertNull(ReleaseVersion::of($this->folder), 'The version names a folder.');
    }
}
