<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller\Admin;

use Fotokoha\Infrastructure\Install\SchemaMigrator;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * After a new version has been uploaded: runs the database migrations
 * at the push of a button.
 *
 * The page needs no login, because the login itself may depend on a
 * migration. All it can do is bring the database to the state the
 * uploaded files expect, which is harmless whoever presses the button.
 */
final class UpdateController extends AbstractController
{
    #[Route('/admin/update', name: 'admin_update', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, SchemaMigrator $schema, LoggerInterface $logger): Response
    {
        if ($schema->isUpToDate()) {
            return $this->redirectToRoute('admin_dashboard');
        }

        $failed = false;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('schema-update', $request->request->getString('_token'))) {
                // Not the security component's exception: for a visitor
                // without login that one leads to the login page.
                throw new AccessDeniedHttpException('Invalid CSRF token.');
            }

            try {
                $schema->migrate();
                $this->addFlash('success', 'update.flash.done');

                return $this->redirectToRoute('admin_dashboard');
            } catch (\Throwable $error) {
                $logger->error('The database update failed: {message}', ['message' => $error->getMessage(), 'exception' => $error]);
                $failed = true;
            }
        }

        return $this->render('admin/update.html.twig', ['failed' => $failed], new Response(status: $failed ? Response::HTTP_INTERNAL_SERVER_ERROR : Response::HTTP_OK));
    }
}
