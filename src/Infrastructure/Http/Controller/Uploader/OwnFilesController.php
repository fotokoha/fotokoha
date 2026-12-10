<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller\Uploader;

use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\UseCase\Uploader\DeleteOwnFile;
use Fotokoha\Application\UseCase\Uploader\DeleteOwnFileHandler;
use Fotokoha\Application\UseCase\Uploader\GetOwnThumbnail;
use Fotokoha\Application\UseCase\Uploader\GetOwnThumbnailHandler;
use Fotokoha\Domain\Event\UploadsNotAccepted;
use Fotokoha\Infrastructure\Http\Uploader\SessionCookie;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What an uploader may do with files already uploaded: see a preview and
 * delete. Originals are never served.
 */
#[Route('/u/{token}/files/{id}', requirements: [
    'token' => '[A-Za-z0-9_-]{22,64}',
    'id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
])]
final class OwnFilesController extends AbstractController
{
    /** Shown for pictures no preview could be made of, e.g. HEIC without Imagick. */
    private const PLACEHOLDER = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96"><rect width="96" height="96" fill="#d3dbe0"/><path fill="#4e6170" d="M24 28h48a4 4 0 0 1 4 4v32a4 4 0 0 1-4 4H24a4 4 0 0 1-4-4V32a4 4 0 0 1 4-4Zm2 34h44L56 44 45 57l-7-8-12 13Zm9-21a5 5 0 1 0 0-10 5 5 0 0 0 0 10Z"/></svg>';

    #[Route('/thumbnail', name: 'uploader_thumbnail', methods: ['GET'])]
    public function thumbnail(string $id, Request $request, GetOwnThumbnailHandler $getThumbnail): Response
    {
        try {
            $jpeg = $getThumbnail(new GetOwnThumbnail((string) SessionCookie::read($request), $id));
        } catch (NotFound|UploadsNotAccepted) {
            throw $this->createNotFoundException();
        }

        $response = new Response($jpeg ?? self::PLACEHOLDER, Response::HTTP_OK, [
            'Content-Type' => null === $jpeg ? 'image/svg+xml' : 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);

        // Only this browser may keep it; ids never get a different picture.
        return $response->setPrivate()->setMaxAge(86400)->setImmutable();
    }

    #[Route('/delete', name: 'uploader_file_delete', methods: ['POST'])]
    public function delete(string $token, string $id, Request $request, DeleteOwnFileHandler $deleteFile): Response
    {
        if (!$this->isCsrfTokenValid('delete-own-file', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $deleteFile(new DeleteOwnFile((string) SessionCookie::read($request), $id));
            $this->addFlash('success', 'upload.files.deleted');
        } catch (NotFound) {
            throw $this->createNotFoundException();
        } catch (UploadsNotAccepted) {
            // The link page explains that the event takes nothing more.
        }

        return $this->redirectToRoute('uploader_session', ['token' => $token]);
    }
}
