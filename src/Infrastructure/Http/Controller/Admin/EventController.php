<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller\Admin;

use Fotokoha\Application\Exception\ApplicationError;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\UseCase\Event\CloseEvent;
use Fotokoha\Application\UseCase\Event\CloseEventHandler;
use Fotokoha\Application\UseCase\Event\CreateEvent;
use Fotokoha\Application\UseCase\Event\CreateEventHandler;
use Fotokoha\Application\UseCase\Event\DeleteEvent;
use Fotokoha\Application\UseCase\Event\DeleteEventHandler;
use Fotokoha\Application\UseCase\Event\EventOverview;
use Fotokoha\Application\UseCase\Event\ListEventOverviewsHandler;
use Fotokoha\Application\UseCase\Event\ListUploadersHandler;
use Fotokoha\Application\UseCase\Event\RemoveUploader;
use Fotokoha\Application\UseCase\Event\RemoveUploaderHandler;
use Fotokoha\Application\UseCase\Event\ReviseEvent;
use Fotokoha\Application\UseCase\Event\ReviseEventHandler;
use Fotokoha\Application\UseCase\Event\SuggestEventFolderHandler;
use Fotokoha\Domain\Event\EventStatus;
use Fotokoha\Domain\Event\ValidityPeriod;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Domain\Shared\RuleViolation;
use Fotokoha\Infrastructure\Http\Form\EventCreateType;
use Fotokoha\Infrastructure\Http\Form\EventEditType;
use Fotokoha\Infrastructure\Http\UserMessage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/events')]
final class EventController extends AbstractController
{
    private const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
    private const GIBIBYTE = 1024 ** 3;
    private const DEFAULT_VALIDITY_DAYS = 14;
    private const DEFAULT_LIMIT_GB = 20;

    public function __construct(
        private readonly ListEventOverviewsHandler $listOverviews,
        private readonly Clock $clock,
        private readonly TranslatorInterface $translator,
        private readonly SuggestEventFolderHandler $suggestFolder,
        private readonly string $timezone,
        private readonly string $storageDir,
    ) {
    }

    #[Route('/new', name: 'admin_event_new', methods: ['GET', 'POST'])]
    public function new(Request $request, CreateEventHandler $createEvent): Response
    {
        $today = $this->clock->now()->setTimezone(new \DateTimeZone($this->timezone));
        $form = $this->createForm(EventCreateType::class, [
            'date' => $today->setTime(0, 0),
            'validUntil' => $today->add(new \DateInterval(\sprintf('P%dD', self::DEFAULT_VALIDITY_DAYS)))->setTime(23, 59),
            'totalLimitGb' => self::DEFAULT_LIMIT_GB,
            'rightsText' => $this->translator->trans('event.default_rights_text'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{title: string, date: \DateTimeImmutable, folder: ?string, validUntil: \DateTimeImmutable, totalLimitGb: int, rightsText: string} $data */
            $data = $form->getData();
            $folder = $this->folderFor($data['folder'], $data['date'], $data['title'], $form);

            if (null !== $folder && $this->validityIsAllowed($data['validUntil'], $this->clock->now(), $form)) {
                try {
                    $eventId = $createEvent(new CreateEvent(
                        $data['title'],
                        $data['date'],
                        $folder,
                        $data['validUntil'],
                        $data['totalLimitGb'] * self::GIBIBYTE,
                        $data['rightsText'],
                    ));

                    $this->addFlash('success', 'event.flash.created');

                    return $this->redirectToRoute('admin_event_show', ['id' => $eventId->value]);
                } catch (InvalidValue|RuleViolation|ApplicationError $error) {
                    $form->addError(new FormError($this->translator->trans(UserMessage::keyFor($error))));
                }
            }
        }

        return $this->render('admin/event/new.html.twig', [
            'form' => $form,
            'storageDir' => $this->storageDir,
            'storageWritable' => is_dir($this->storageDir) ? is_writable($this->storageDir) : is_writable(\dirname($this->storageDir)),
        ]);
    }

    /**
     * For the form: the folder Fotokoha would choose for this date and title.
     */
    #[Route('/folder-suggestion', name: 'admin_event_folder_suggestion', methods: ['GET'])]
    public function folderSuggestion(Request $request): JsonResponse
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->query->getString('date'));

        return new JsonResponse([
            'folder' => false === $date ? null : ($this->suggestFolder)($date, mb_substr($request->query->getString('title'), 0, 150)),
        ]);
    }

    #[Route('/{id}', name: 'admin_event_show', requirements: ['id' => self::UUID], methods: ['GET'])]
    public function show(string $id, Request $request, ListUploadersHandler $listUploaders): Response
    {
        $overview = $this->overviewOf($id);
        $event = $overview->event;

        return $this->render('admin/event/show.html.twig', [
            'overview' => $overview,
            'uploaders' => $listUploaders($id),
            'uploadLink' => $request->getSchemeAndHttpHost().$request->getBasePath().'/u/'.$event->linkToken()->value,
            'latestPossibleEnd' => $event->validity()->latestPossibleEnd(),
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_event_edit', requirements: ['id' => self::UUID], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, ReviseEventHandler $reviseEvent): Response
    {
        $event = $this->overviewOf($id)->event;

        if (EventStatus::Closed === $event->status()) {
            $this->addFlash('error', 'error.event_closed');

            return $this->redirectToRoute('admin_event_show', ['id' => $id]);
        }

        $currentLimitGb = intdiv($event->totalLimit()->maximum->bytes, self::GIBIBYTE);
        $form = $this->createForm(EventEditType::class, [
            'title' => $event->title(),
            'validUntil' => $event->validity()->endsAt,
            'totalLimitGb' => $currentLimitGb,
            'rightsText' => $event->rightsDeclaration()->text,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{title: string, validUntil: \DateTimeImmutable, totalLimitGb: int, rightsText: string} $data */
            $data = $form->getData();
            $validity = $event->validity();
            $extended = $data['validUntil']->getTimestamp() !== $validity->endsAt->getTimestamp();

            if ($extended && $data['validUntil'] < $validity->endsAt) {
                $form->get('validUntil')->addError(new FormError($this->translator->trans('event.error.valid_until_shorter')));
            } elseif (!$extended || $this->validityIsAllowed($data['validUntil'], $validity->startsAt, $form)) {
                try {
                    $reviseEvent(new ReviseEvent(
                        $id,
                        $data['title'],
                        $data['totalLimitGb'] === $currentLimitGb ? null : $data['totalLimitGb'] * self::GIBIBYTE,
                        $data['rightsText'],
                        $extended ? $data['validUntil'] : null,
                    ));

                    $this->addFlash('success', 'event.flash.saved');

                    return $this->redirectToRoute('admin_event_show', ['id' => $id]);
                } catch (InvalidValue|RuleViolation|ApplicationError $error) {
                    $form->addError(new FormError($this->translator->trans(UserMessage::keyFor($error))));
                }
            }
        }

        return $this->render('admin/event/edit.html.twig', [
            'form' => $form,
            'event' => $event,
            'latestPossibleEnd' => $event->validity()->latestPossibleEnd(),
        ]);
    }

    #[Route('/{id}/close', name: 'admin_event_close', requirements: ['id' => self::UUID], methods: ['POST'])]
    public function close(string $id, Request $request, CloseEventHandler $closeEvent): Response
    {
        if (!$this->isCsrfTokenValid('close-event', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $closeEvent(new CloseEvent($id));
            $this->addFlash('success', 'event.flash.closed');
        } catch (ApplicationError) {
            throw $this->createNotFoundException();
        }

        return $this->redirectToRoute('admin_event_show', ['id' => $id]);
    }

    #[Route('/{id}/delete', name: 'admin_event_delete', requirements: ['id' => self::UUID], methods: ['POST'])]
    public function delete(string $id, Request $request, DeleteEventHandler $deleteEvent): Response
    {
        if (!$this->isCsrfTokenValid('delete-event', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $deleteEvent(new DeleteEvent($id));
        } catch (NotFound) {
            throw $this->createNotFoundException();
        } catch (ApplicationError $error) {
            $this->addFlash('error', UserMessage::keyFor($error));

            return $this->redirectToRoute('admin_event_show', ['id' => $id]);
        }

        $this->addFlash('success', 'event.flash.deleted');

        return $this->redirectToRoute('admin_dashboard');
    }

    #[Route('/{id}/uploaders/{sessionId}/remove', name: 'admin_event_uploader_remove', requirements: ['id' => self::UUID, 'sessionId' => self::UUID], methods: ['POST'])]
    public function removeUploader(string $id, string $sessionId, Request $request, RemoveUploaderHandler $removeUploader): Response
    {
        if (!$this->isCsrfTokenValid('remove-uploader', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $removeUploader(new RemoveUploader($id, $sessionId));
            $this->addFlash('success', 'event.flash.uploader_removed');
        } catch (NotFound) {
            throw $this->createNotFoundException();
        } catch (ApplicationError $error) {
            $this->addFlash('error', UserMessage::keyFor($error));
        }

        return $this->redirectToRoute('admin_event_show', ['id' => $id]);
    }

    private function overviewOf(string $id): EventOverview
    {
        foreach (($this->listOverviews)() as $overview) {
            if ($overview->event->id()->value === $id) {
                return $overview;
            }
        }

        throw $this->createNotFoundException();
    }

    /**
     * Without an entry the folder is the one the form would have suggested.
     *
     * @param FormInterface<array<string, mixed>> $form
     */
    private function folderFor(?string $given, \DateTimeImmutable $date, string $title, FormInterface $form): ?string
    {
        if (null !== $given && '' !== $given) {
            return $given;
        }

        $suggestion = ($this->suggestFolder)($date, $title);

        if (null === $suggestion) {
            $form->get('folder')->addError(new FormError($this->translator->trans('event.error.folder_required')));
        }

        return $suggestion;
    }

    /**
     * @param FormInterface<array<string, mixed>> $form
     */
    private function validityIsAllowed(\DateTimeImmutable $validUntil, \DateTimeImmutable $startsAt, FormInterface $form): bool
    {
        $latest = $startsAt->add(new \DateInterval(\sprintf('P%dD', ValidityPeriod::MAX_DAYS)));

        if ($validUntil <= $this->clock->now()) {
            $key = 'event.error.valid_until_past';
        } elseif ($validUntil > $latest) {
            $key = 'event.error.valid_until_too_long';
        } else {
            return true;
        }

        $form->get('validUntil')->addError(new FormError(
            $this->translator->trans($key, ['%days%' => ValidityPeriod::MAX_DAYS]),
        ));

        return false;
    }
}
