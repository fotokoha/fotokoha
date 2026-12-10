<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller;

use Fotokoha\Application\Exception\ApplicationError;
use Fotokoha\Application\UseCase\Admin\RegisterAdmin;
use Fotokoha\Application\UseCase\Admin\RegisterAdminHandler;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Infrastructure\Http\Form\AdminCreateType;
use Fotokoha\Infrastructure\Http\Form\InstallSettingsType;
use Fotokoha\Infrastructure\Http\UserMessage;
use Fotokoha\Infrastructure\Install\DatabaseAccess;
use Fotokoha\Infrastructure\Install\EnvFile;
use Fotokoha\Infrastructure\Install\InstallCode;
use Fotokoha\Infrastructure\Install\Requirements;
use Fotokoha\Infrastructure\Install\SchemaMigrator;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The web installer, for webspace without a console. Three steps: what
 * the server offers, the settings of this installation, and the database
 * tables together with the first admin account.
 *
 * Before any of it, the visitor has to enter the code from a file in the
 * program folder (`InstallCode`): an installer open to the first comer
 * would hand the webspace to whoever finds it.
 *
 * The settings go into `.env.local` at the end of the second step. The
 * third step is a new request and therefore already works with them.
 * `SetupGateListener` takes these addresses away once APP_INSTALLED is set.
 */
#[Route('/install')]
final class InstallController extends AbstractController
{
    private const UNLOCKED = 'install_unlocked';

    public function __construct(
        private readonly EnvFile $envFile,
        private readonly InstallCode $installCode,
        private readonly RateLimiterFactoryInterface $installUnlockLimiter,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private readonly string $secret,
        private readonly Requirements $requirements,
        private readonly TranslatorInterface $translator,
        private readonly string $projectDir,
    ) {
    }

    #[Route('', name: 'install_start', methods: ['GET', 'POST'])]
    public function start(Request $request): Response
    {
        if ($this->isLocked($request)) {
            return $this->unlock($request);
        }

        $requirements = $this->requirements->check($request->isSecure());

        return $this->render('install/start.html.twig', [
            'requirements' => $requirements,
            'canContinue' => Requirements::allowInstallation($requirements),
        ]);
    }

    #[Route('/settings', name: 'install_settings', methods: ['GET', 'POST'])]
    public function settings(Request $request): Response
    {
        if ($this->isLocked($request)) {
            return $this->redirectToRoute('install_start');
        }

        if (!Requirements::allowInstallation($this->requirements->check($request->isSecure()))) {
            return $this->redirectToRoute('install_start');
        }

        $form = $this->createForm(InstallSettingsType::class, [
            'dbHost' => 'localhost',
            'dbPort' => 3306,
            'storageDir' => $this->projectDir.'/var/storage',
            'locale' => \in_array($request->getLocale(), ['de', 'en'], true) ? $request->getLocale() : 'de',
            'timezone' => 'Europe/Berlin',
            'mailTransport' => InstallSettingsType::MAIL_NATIVE,
            'smtpPort' => 587,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{dbHost: string, dbPort: int, dbName: string, dbUser: string, dbPassword: ?string, clubName: ?string, storageDir: string, locale: string, timezone: string, mailTransport: string, mailFrom: ?string, smtpHost: ?string, smtpPort: int, smtpUser: ?string, smtpPassword: ?string} $data */
            $data = $form->getData();
            $database = new DatabaseAccess($data['dbHost'], $data['dbPort'], $data['dbName'], $data['dbUser'], (string) $data['dbPassword']);
            $storageDir = rtrim($data['storageDir'], '/\\');

            $refusal = $database->failure();

            if (null !== $refusal) {
                $form->addError(new FormError($this->translator->trans('install.error.database', ['%reason%' => $refusal])));
            }

            $storageProblem = $this->storageProblem($storageDir);

            if (null !== $storageProblem) {
                $form->get('storageDir')->addError(new FormError($this->translator->trans($storageProblem)));
            }

            if (null === $refusal && null === $storageProblem) {
                $settings = [
                    'APP_SECRET' => bin2hex(random_bytes(32)),
                    'DATABASE_URL' => $database->url(),
                    'STORAGE_DIR' => $storageDir,
                    // The settings file cannot hold a straight apostrophe.
                    'APP_CLUB_NAME' => str_replace("'", '’', trim((string) $data['clubName'])),
                    'APP_LOCALE' => $data['locale'],
                    'APP_TIMEZONE' => $data['timezone'],
                    // The address the installing admin is using right now.
                    'APP_URL' => $request->getSchemeAndHttpHost(),
                    'MAILER_DSN' => self::mailerDsn($data),
                    'CRON_TOKEN' => bin2hex(random_bytes(24)),
                    'APP_INSTALLED' => '0',
                ];

                if ('' !== (string) $data['mailFrom']) {
                    $settings['MAILER_FROM'] = (string) $data['mailFrom'];
                }

                $this->envFile->write($settings);

                return $this->redirectToRoute('install_account');
            }
        }

        return $this->render('install/settings.html.twig', ['form' => $form]);
    }

    #[Route('/account', name: 'install_account', methods: ['GET', 'POST'])]
    public function account(
        Request $request,
        SchemaMigrator $schema,
        RegisterAdminHandler $registerAdmin,
        LoggerInterface $logger,
    ): Response {
        if ($this->isLocked($request)) {
            return $this->redirectToRoute('install_start');
        }

        if (!$this->envFile->exists()) {
            return $this->redirectToRoute('install_settings');
        }

        $form = $this->createForm(AdminCreateType::class, ['receivesDigest' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{email: string, password: string, receivesDigest: bool} $data */
            $data = $form->getData();

            try {
                $schema->migrate();
                $registerAdmin(new RegisterAdmin($data['email'], $data['password'], $data['receivesDigest']));
                $this->envFile->write(['APP_INSTALLED' => '1']);
                $this->installCode->remove();
                $request->getSession()->remove(self::UNLOCKED);
                $this->addFlash('success', 'install.flash.done');

                return $this->redirectToRoute('admin_login');
            } catch (InvalidValue|ApplicationError $error) {
                $form->addError(new FormError($this->translator->trans(UserMessage::keyFor($error))));
            } catch (\Throwable $error) {
                $logger->error('The installation failed: {message}', ['message' => $error->getMessage(), 'exception' => $error]);
                $form->addError(new FormError($this->translator->trans('install.error.tables', ['%reason%' => $error->getMessage()])));
            }
        }

        return $this->render('install/account.html.twig', ['form' => $form]);
    }

    private function isLocked(Request $request): bool
    {
        return true !== $request->getSession()->get(self::UNLOCKED);
    }

    /**
     * Asks for the code from the file and remembers a right answer for
     * this browser session.
     */
    private function unlock(Request $request): Response
    {
        $codeFileReady = $this->installCode->ensure();
        $wrong = false;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('install-unlock', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $limiter = $this->installUnlockLimiter->create(hash_hmac('sha256', $request->getClientIp() ?? '', $this->secret));

            if (!$limiter->consume()->isAccepted()) {
                throw new TooManyRequestsHttpException();
            }

            if ($this->installCode->matches($request->request->getString('code'))) {
                $request->getSession()->migrate(true);
                $request->getSession()->set(self::UNLOCKED, true);

                return $this->redirectToRoute('install_start');
            }

            $wrong = true;
        }

        return $this->render('install/unlock.html.twig', [
            'codeFile' => $this->installCode->location($this->projectDir),
            'codeFileReady' => $codeFileReady,
            'wrong' => $wrong,
        ], new Response(status: $wrong ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * Creates the folder if need be.
     *
     * @return string|null translation key of what is wrong with it
     */
    private function storageProblem(string $storageDir): ?string
    {
        if ($this->isBelowTheWebRoot($storageDir)) {
            return 'install.error.storage_public';
        }

        if (!is_dir($storageDir) && !@mkdir($storageDir, 0755, true) && !is_dir($storageDir)) {
            return 'install.error.storage_create';
        }

        if (!is_writable($storageDir)) {
            return 'install.error.storage_writable';
        }

        // Once more with links and ".." resolved.
        return $this->isBelowTheWebRoot((string) realpath($storageDir)) ? 'install.error.storage_public' : null;
    }

    private function isBelowTheWebRoot(string $path): bool
    {
        $resolved = realpath($this->projectDir.'/public');
        $webRoot = (false === $resolved ? $this->projectDir.'/public' : $resolved).'/';

        return str_starts_with(str_replace('\\', '/', $path).'/', str_replace('\\', '/', $webRoot));
    }

    /**
     * @param array{mailTransport: string, smtpHost: ?string, smtpPort: int, smtpUser: ?string, smtpPassword: ?string} $data
     */
    private static function mailerDsn(array $data): string
    {
        if (InstallSettingsType::MAIL_NATIVE === $data['mailTransport']) {
            return 'native://default';
        }

        if (InstallSettingsType::MAIL_SMTP !== $data['mailTransport']) {
            return 'null://null';
        }

        $login = '' === (string) $data['smtpUser']
            ? ''
            : rawurlencode((string) $data['smtpUser']).':'.rawurlencode((string) $data['smtpPassword']).'@';

        // Port 465 speaks TLS from the first byte; the others upgrade with STARTTLS.
        return \sprintf('%s://%s%s:%d', 465 === $data['smtpPort'] ? 'smtps' : 'smtp', $login, (string) $data['smtpHost'], $data['smtpPort']);
    }
}
