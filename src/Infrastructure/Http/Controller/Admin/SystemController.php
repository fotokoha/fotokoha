<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller\Admin;

use Fotokoha\Application\Port\FileStorage;
use Fotokoha\Infrastructure\Install\ReleaseVersion;
use Fotokoha\Infrastructure\Install\Requirements;
use Fotokoha\Infrastructure\Install\UpdateCheck;
use Fotokoha\Infrastructure\Mail\MailSettings;
use Fotokoha\Infrastructure\System\ErrorLog;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What this server offers and how the installation is set up: the cron
 * address to enter at the hoster, and a test for the mail settings.
 */
#[Route('/admin/system')]
final class SystemController extends AbstractController
{
    private const LOG_ENTRIES = 20;

    public function __construct(
        private readonly Requirements $requirements,
        private readonly FileStorage $storage,
        #[Autowire('%env(CRON_TOKEN)%')]
        #[\SensitiveParameter]
        private readonly string $cronToken,
        private readonly MailSettings $mailSettings,
        private readonly ErrorLog $errorLog,
        private readonly UpdateCheck $updateCheck,
        private readonly string $mailFrom,
        private readonly string $projectDir,
    ) {
    }

    #[Route('', name: 'admin_system', methods: ['GET'])]
    public function show(Request $request): Response
    {
        return $this->page($request);
    }

    #[Route('/test-mail', name: 'admin_system_test_mail', methods: ['POST'])]
    public function testMail(Request $request, MailerInterface $mailer, TranslatorInterface $translator): Response
    {
        if (!$this->isCsrfTokenValid('system-test-mail', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $recipient = $this->getUser()?->getUserIdentifier() ?? throw $this->createAccessDeniedException();

        try {
            $email = (new Email())
                ->from($this->mailSettings->sender())
                ->to($recipient)
                ->subject($translator->trans('system.mail.test_subject'))
                ->text($translator->trans('system.mail.test_body'));
            $email->getHeaders()->addTextHeader('Content-Language', $request->getLocale());
            $mailer->send($email);
        } catch (TransportExceptionInterface $error) {
            // Shown as it is: the admin needs the mail server's answer to fix the settings.
            return $this->page($request, mailError: $error->getMessage());
        }

        return $this->page($request, mailSentTo: $recipient);
    }

    private function page(Request $request, ?string $mailSentTo = null, ?string $mailError = null): Response
    {
        return $this->render('admin/system/show.html.twig', [
            'version' => ReleaseVersion::of($this->projectDir),
            'updateCheckEnabled' => $this->updateCheck->isEnabled(),
            'updateCheckOff' => $this->updateCheck->isSwitchedOff(),
            'updateVersion' => $available = $this->updateCheck->availableVersion(),
            'updateUrl' => null === $available ? null : UpdateCheck::releasePage($available),
            'updateCheckedAt' => $this->updateCheck->lastCheckedAt(),
            'updateCheckFailed' => $this->updateCheck->lastCheckFailed(),
            'requirements' => $this->requirements->check($request->isSecure()),
            'freeSpace' => $this->storage->freeSpace(),
            'cronUrl' => 1 === preg_match('/^[A-Za-z0-9_-]{32,128}\z/', $this->cronToken)
                ? $this->generateUrl('cron', ['token' => $this->cronToken], UrlGeneratorInterface::ABSOLUTE_URL)
                : null,
            'mailTransport' => $this->mailSettings->transport(),
            'mailFrom' => $this->mailFrom,
            'logEntries' => $this->errorLog->latest(self::LOG_ENTRIES),
            'logFile' => 'var/log/'.ErrorLog::FILE_NAME,
            'mailSentTo' => $mailSentTo,
            'mailError' => $mailError,
        ], new Response(status: null === $mailError ? Response::HTTP_OK : Response::HTTP_BAD_GATEWAY));
    }
}
