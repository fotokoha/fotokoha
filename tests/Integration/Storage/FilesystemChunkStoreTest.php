<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Storage;

use Fotokoha\Application\Upload\PendingUploadId;
use Fotokoha\Infrastructure\Storage\FilesystemChunkStore;
use Fotokoha\Tests\Support\TemporaryFolder;
use PHPUnit\Framework\TestCase;

final class FilesystemChunkStoreTest extends TestCase
{
    private string $folder;
    private FilesystemChunkStore $store;
    private PendingUploadId $id;

    protected function setUp(): void
    {
        $this->folder = TemporaryFolder::fresh('chunk-store');
        $this->store = new FilesystemChunkStore($this->folder.'/chunks');
        $this->id = PendingUploadId::fromString('00000000-0000-4000-8000-000000000001');
    }

    public function testChunksAreAssembledAndHashedAsTheyArrive(): void
    {
        $content = random_bytes(700_000);
        $this->store->create($this->id);

        foreach (str_split($content, 250_000) as $chunk) {
            self::assertSame(\strlen($chunk), $this->store->append($this->id, self::stream($chunk), 1_000_000));
        }

        $completed = $this->store->complete($this->id);

        self::assertSame(700_000, $completed->size->bytes);
        self::assertSame(hash('sha256', $content), $completed->hash->value);
        self::assertSame($content, file_get_contents($completed->localPath));
    }

    public function testTheHashSurvivesBetweenRequests(): void
    {
        $this->store->create($this->id);
        $this->store->append($this->id, self::stream('first '), 100);

        $laterRequest = new FilesystemChunkStore($this->folder.'/chunks');
        $laterRequest->append($this->id, self::stream('second'), 100);

        self::assertSame(hash('sha256', 'first second'), $laterRequest->complete($this->id)->hash->value);
    }

    public function testOneByteTooManyIsReportedButNoMoreIsRead(): void
    {
        $this->store->create($this->id);

        self::assertSame(11, $this->store->append($this->id, self::stream(str_repeat('x', 500)), 10));
    }

    public function testBytesLeftBehindByABrokenRequestAreCutOff(): void
    {
        $this->store->create($this->id);
        $this->store->append($this->id, self::stream('complete'), 100);
        file_put_contents($this->folder.'/chunks/'.$this->id->value.'.part', 'half a chu', \FILE_APPEND);

        $this->store->append($this->id, self::stream(' chunk'), 100);
        $completed = $this->store->complete($this->id);

        self::assertSame('complete chunk', file_get_contents($completed->localPath));
        self::assertSame(hash('sha256', 'complete chunk'), $completed->hash->value);
    }

    public function testADiscardedUploadLeavesNothingBehind(): void
    {
        $this->store->create($this->id);
        $this->store->append($this->id, self::stream('data'), 100);
        $this->store->discard($this->id);
        $this->store->discard($this->id);

        self::assertSame(['.htaccess'], array_values(array_diff((array) scandir($this->folder.'/chunks'), ['.', '..'])));
    }

    public function testTheFolderRefusesWebAccess(): void
    {
        $this->store->create($this->id);

        self::assertStringContainsString('Require all denied', (string) file_get_contents($this->folder.'/chunks/.htaccess'));
    }

    public function testAnUnknownUploadIsAnError(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->store->append($this->id, self::stream('data'), 100);
    }

    /**
     * @return resource
     */
    private static function stream(string $content)
    {
        $stream = fopen('php://temp', 'r+');
        \assert(false !== $stream);
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }
}
