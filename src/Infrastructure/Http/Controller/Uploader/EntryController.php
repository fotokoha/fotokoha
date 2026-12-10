<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller\Uploader;

use Fotokoha\Application\Exception\ApplicationError;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\UseCase\Uploader\ListOwnFiles;
use Fotokoha\Application\UseCase\Uploader\ListOwnFilesHandler;
use Fotokoha\Application\UseCase\Uploader\OpenUploadLink;
use Fotokoha\Application\UseCase\Uploader\OpenUploadLinkHandler;
use Fotokoha\Application\UseCase\Uploader\StartSession;
use Fotokoha\Application\UseCase\Uploader\StartSessionHandler;
use Fotokoha\Application\UseCase\Uploader\UploadLinkView;
use Fotokoha\Domain\Event\UploadsNotAccepted;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Upload\UploadLimits;
use Fotokoha\Infrastructure\Http\Form\UploaderStartType;
use Fotokoha\Infrastructure\Http\Uploader\InAppBrowser;
use Fotokoha\Infrastructure\Http\Uploader\SessionCookie;
use Fotokoha\Infrastructure\Http\UserMessage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Where an uploader arrives: the link page, the consent form and the page
 * of the running session.
 */
#[Route('/u/{token}', requirements: ['token' => '[A-Za-z0-9_-]{22,64}'])]
final class EntryController extends AbstractController
{
    public function __construct(
        private readonly OpenUploadLinkHandler $openLink,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('', name: 'uploader_entry', methods: ['GET', 'POST'])]
    public function entry(string $token, Request $request, StartSessionHandler $startSession): Response
    {
        $view = $this->open($token, $request);

        if (!$view->acceptingUploads) {
            return $this->render('uploader/closed.html.twig', ['view' => $view], new Response(status: Response::HTTP_GONE));
        }

        $startAnew = $request->isMethod('POST') || $request->query->getBoolean('new');

        if (null !== $view->resumableSession && !$startAnew) {
            return $this->render('uploader/resume.html.twig', ['view' => $view, 'token' => $token]);
        }

        $form = $this->createForm(UploaderStartType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{name: ?string, attribution: bool, consent: bool} $data */
            $data = $form->getData();

            try {
                $started = $startSession(new StartSession($token, $data['name'], $data['consent'], $data['attribution']));

                $response = $this->redirectToRoute('uploader_session', ['token' => $token]);
                $response->headers->setCookie(SessionCookie::issue(
                    $started->sessionToken,
                    $this->generateUrl('uploader_entry', ['token' => $token]),
                    $view->event->validity()->endsAt,
                    $request->isSecure(),
                ));

                return $response;
            } catch (UploadsNotAccepted) {
                return $this->redirectToRoute('uploader_entry', ['token' => $token]);
            } catch (InvalidValue|ApplicationError $error) {
                $form->addError(new FormError($this->translator->trans(UserMessage::keyFor($error))));
            }
        }

        return $this->render('uploader/start.html.twig', [
            'view' => $view,
            'form' => $form,
            'inAppBrowser' => InAppBrowser::isLikely($request->headers->get('User-Agent')),
        ]);
    }

    #[Route('/files', name: 'uploader_session', methods: ['GET'])]
    public function session(string $token, Request $request, ListOwnFilesHandler $listOwnFiles): Response
    {
        $view = $this->open($token, $request);

        // Without a running session of this browser for this event, the
        // link page decides what to show: the form or the closed notice.
        if (null === $view->resumableSession) {
            return $this->redirectToRoute('uploader_entry', ['token' => $token]);
        }

        return $this->render('uploader/session.html.twig', [
            'view' => $view,
            'session' => $view->resumableSession,
            'token' => $token,
            'files' => $listOwnFiles(new ListOwnFiles((string) SessionCookie::read($request))),
            'maxFileSize' => UploadLimits::perFile()->maximum,
        ]);
    }

    private function open(string $token, Request $request): UploadLinkView
    {
        try {
            return ($this->openLink)(new OpenUploadLink($token, SessionCookie::read($request)));
        } catch (NotFound) {
            throw $this->createNotFoundException();
        }
    }
}
