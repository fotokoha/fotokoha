<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional\Uploader;

use Fotokoha\Application\Port\EventRepository;
use Fotokoha\Application\UseCase\Event\CreateEvent;
use Fotokoha\Application\UseCase\Event\CreateEventHandler;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The steps several functional tests need before their own subject
 * starts: an event, a consenting uploader, an uploaded file.
 */
trait UploaderScenario
{
    /**
     * @return string the path of the upload link
     */
    private static function createEventLink(string $title = 'Sommerfest', string $folder = 'sommerfest'): string
    {
        $eventId = self::getContainer()->get(CreateEventHandler::class)(new CreateEvent(
            $title,
            new \DateTimeImmutable('2026-07-04'),
            $folder,
            new \DateTimeImmutable('+10 days'),
            1024 ** 3,
            'The club may use my pictures.',
        ));

        foreach (self::getContainer()->get(EventRepository::class)->all() as $event) {
            if ($event->id()->equals($eventId)) {
                return '/u/'.$event->linkToken()->value;
            }
        }

        self::fail('The event was not stored.');
    }

    private static function consent(KernelBrowser $client, string $link, string $name = 'Anna'): void
    {
        $client->request('GET', $link.'?new=1');
        $client->submitForm('Weiter zum Hochladen', [
            'uploader_start[name]' => $name,
            'uploader_start[consent]' => '1',
        ]);
    }

    /**
     * @return string the address of the announced upload
     */
    private static function announceUpload(KernelBrowser $client, string $link, int $length, string $fileName = 'a.jpg'): string
    {
        $client->request('POST', $link.'/uploads', server: [
            'HTTP_TUS_RESUMABLE' => '1.0.0',
            'HTTP_UPLOAD_LENGTH' => (string) $length,
            'HTTP_UPLOAD_METADATA' => 'filename '.base64_encode($fileName),
        ]);

        return (string) $client->getResponse()->headers->get('Location');
    }

    private static function uploadFile(KernelBrowser $client, string $link, string $content, string $fileName = 'a.jpg'): void
    {
        $client->request('PATCH', self::announceUpload($client, $link, \strlen($content), $fileName), server: [
            'HTTP_TUS_RESUMABLE' => '1.0.0',
            'HTTP_UPLOAD_OFFSET' => '0',
            'CONTENT_TYPE' => 'application/offset+octet-stream',
        ], content: $content);

        self::assertResponseStatusCodeSame(204);
    }
}
