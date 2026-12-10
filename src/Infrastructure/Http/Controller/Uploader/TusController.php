<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller\Uploader;

use Fotokoha\Application\Exception\ApplicationError;
use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\FileRejected;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Exception\StorageFull;
use Fotokoha\Application\UseCase\Upload\AppendChunk;
use Fotokoha\Application\UseCase\Upload\AppendChunkHandler;
use Fotokoha\Application\UseCase\Upload\BeginUpload;
use Fotokoha\Application\UseCase\Upload\BeginUploadHandler;
use Fotokoha\Application\UseCase\Upload\CancelUpload;
use Fotokoha\Application\UseCase\Upload\CancelUploadHandler;
use Fotokoha\Application\UseCase\Upload\GetUploadProgress;
use Fotokoha\Application\UseCase\Upload\GetUploadProgressHandler;
use Fotokoha\Domain\Event\UploadsNotAccepted;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Shared\LimitExceeded;
use Fotokoha\Domain\Shared\RuleViolation;
use Fotokoha\Domain\Upload\UploadLimits;
use Fotokoha\Infrastructure\Http\Uploader\SessionCookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The part of the tus 1.0.0 resumable upload protocol Fotokoha needs: the
 * core protocol plus the "creation" and "termination" extensions.
 *
 * Every request must carry the Tus-Resumable header. A page on another
 * site cannot add it without a CORS preflight, which is never granted, so
 * the header also keeps other sites from uploading with the uploader's
 * cookie.
 */
#[AsController]
#[Route('/u/{token}/uploads', requirements: ['token' => '[A-Za-z0-9_-]{22,64}'])]
final readonly class TusController
{
    public const ERROR_HEADER = 'X-Fotokoha-Error';

    private const VERSION = '1.0.0';
    private const UPLOAD_ID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
    private const CHUNK_CONTENT_TYPE = 'application/offset+octet-stream';

    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    #[Route('', name: 'uploader_tus_options', methods: ['OPTIONS'])]
    #[Route('/{id}', name: 'uploader_tus_options_one', requirements: ['id' => self::UPLOAD_ID], methods: ['OPTIONS'])]
    public function options(): Response
    {
        return $this->respond(Response::HTTP_NO_CONTENT, [
            'Tus-Version' => self::VERSION,
            'Tus-Extension' => 'creation,termination',
            'Tus-Max-Size' => (string) UploadLimits::perFile()->maximum->bytes,
        ]);
    }

    #[Route('', name: 'uploader_tus_create', methods: ['POST'])]
    public function create(string $token, Request $request, BeginUploadHandler $beginUpload): Response
    {
        return $this->guarded($request, function (string $sessionToken) use ($token, $request, $beginUpload): Response {
            $length = $request->headers->get('Upload-Length');

            if (null === $length || 1 !== preg_match('/^\d{1,19}\z/', $length)) {
                // Also answers Upload-Defer-Length: the size must be known up front.
                return $this->refuse(Response::HTTP_BAD_REQUEST, 'invalid');
            }

            $uploadId = $beginUpload(new BeginUpload(
                $sessionToken,
                self::fileNameFrom($request->headers->get('Upload-Metadata')),
                (int) $length,
            ));

            return $this->respond(Response::HTTP_CREATED, [
                'Location' => $this->urls->generate('uploader_tus_append', ['token' => $token, 'id' => $uploadId->value]),
                'Upload-Offset' => '0',
            ]);
        });
    }

    #[Route('/{id}', name: 'uploader_tus_progress', requirements: ['id' => self::UPLOAD_ID], methods: ['HEAD'])]
    public function progress(string $id, Request $request, GetUploadProgressHandler $getProgress): Response
    {
        return $this->guarded($request, function (string $sessionToken) use ($id, $getProgress): Response {
            $progress = $getProgress(new GetUploadProgress($sessionToken, $id));

            return $this->respond(Response::HTTP_OK, [
                'Upload-Offset' => (string) $progress->offset->bytes,
                'Upload-Length' => (string) $progress->announcedSize->bytes,
                'Cache-Control' => 'no-store',
            ]);
        });
    }

    #[Route('/{id}', name: 'uploader_tus_append', requirements: ['id' => self::UPLOAD_ID], methods: ['PATCH'])]
    public function append(string $id, Request $request, AppendChunkHandler $appendChunk): Response
    {
        return $this->guarded($request, function (string $sessionToken) use ($id, $request, $appendChunk): Response {
            $offset = $request->headers->get('Upload-Offset');

            if (self::CHUNK_CONTENT_TYPE !== $request->headers->get('Content-Type')
                || null === $offset
                || 1 !== preg_match('/^\d{1,19}\z/', $offset)
            ) {
                return $this->refuse(Response::HTTP_BAD_REQUEST, 'invalid');
            }

            $progress = $appendChunk(new AppendChunk($sessionToken, $id, (int) $offset, $request->getContent(true)));

            return $this->respond(Response::HTTP_NO_CONTENT, ['Upload-Offset' => (string) $progress->offset->bytes]);
        });
    }

    #[Route('/{id}', name: 'uploader_tus_cancel', requirements: ['id' => self::UPLOAD_ID], methods: ['DELETE'])]
    public function cancel(string $id, Request $request, CancelUploadHandler $cancelUpload): Response
    {
        return $this->guarded($request, function (string $sessionToken) use ($id, $cancelUpload): Response {
            $cancelUpload(new CancelUpload($sessionToken, $id));

            return $this->respond(Response::HTTP_NO_CONTENT);
        });
    }

    /**
     * @param \Closure(string): Response $action receives the session token
     */
    private function guarded(Request $request, \Closure $action): Response
    {
        if (self::VERSION !== $request->headers->get('Tus-Resumable')) {
            return $this->respond(Response::HTTP_PRECONDITION_FAILED, ['Tus-Version' => self::VERSION]);
        }

        $sessionToken = SessionCookie::read($request);

        if (null === $sessionToken) {
            return $this->refuse(Response::HTTP_NOT_FOUND, 'no-session');
        }

        try {
            return $action($sessionToken);
        } catch (NotFound) {
            return $this->refuse(Response::HTTP_NOT_FOUND, 'not-found');
        } catch (UploadsNotAccepted) {
            return $this->refuse(Response::HTTP_GONE, 'closed');
        } catch (LimitExceeded $error) {
            return $this->refuse(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, 'limit-'.$error->scope->value);
        } catch (StorageFull) {
            return $this->refuse(Response::HTTP_INSUFFICIENT_STORAGE, 'storage-full');
        } catch (FileRejected) {
            return $this->refuse(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, 'rejected');
        } catch (Conflict) {
            // The client asks with HEAD where to continue and tries again.
            return $this->refuse(Response::HTTP_CONFLICT, 'conflict');
        } catch (InvalidValue|RuleViolation|ApplicationError) {
            return $this->refuse(Response::HTTP_BAD_REQUEST, 'invalid');
        }
    }

    /**
     * @param array<string, string> $headers
     */
    private function respond(int $status, array $headers = []): Response
    {
        return new Response('', $status, $headers + ['Tus-Resumable' => self::VERSION]);
    }

    /**
     * The code tells the page which message to show; no details leak.
     */
    private function refuse(int $status, string $code): Response
    {
        return new Response($code, $status, [
            'Tus-Resumable' => self::VERSION,
            'Content-Type' => 'text/plain; charset=UTF-8',
            self::ERROR_HEADER => $code,
        ]);
    }

    /**
     * Upload-Metadata is a comma-separated list of "key base64value" pairs.
     */
    private static function fileNameFrom(?string $metadata): string
    {
        $values = [];

        foreach (explode(',', $metadata ?? '') as $pair) {
            $parts = explode(' ', trim($pair), 2);
            $decoded = base64_decode($parts[1] ?? '', true);

            if (false !== $decoded) {
                $values[$parts[0]] = $decoded;
            }
        }

        $name = $values['filename'] ?? $values['name'] ?? '';

        return '' === $name ? 'upload' : $name;
    }
}
