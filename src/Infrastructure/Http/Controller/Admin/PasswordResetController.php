<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller\Admin;

use Fotokoha\Application\Exception\ApplicationError;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\UseCase\Admin\RequestPasswordReset;
use Fotokoha\Application\UseCase\Admin\RequestPasswordResetHandler;
use Fotokoha\Application\UseCase\Admin\ResetPassword;
use Fotokoha\Application\UseCase\Admin\ResetPasswordHandler;
use Fotokoha\Infrastructure\Http\Form\PasswordForgotType;
use Fotokoha\Infrastructure\Http\Form\PasswordResetType;
use Fotokoha\Infrastructure\Http\UserMessage;
use Fotokoha\Infrastructure\Mail\MailSettings;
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
 * "Forgot password": a link by mail that works once, for one hour. Both
 * pages are reachable without login. Neither tells whether an account
 * exists for an address.
 */
#[Route('/admin/password')]
final class PasswordResetController extends AbstractController
{
    public function __construct(
        private readonly MailSettings $mailSettings,
        private readonly RateLimiterFactoryInterface $adminResetLimiter,
        private readonly RateLimiterFactoryInterface $adminResetAddressLimiter,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private readonly string $secret,
    ) {
    }

    #[Route('/forgot', name: 'admin_password_forgot', methods: ['GET', 'POST'])]
    public function forgot(Request $request, RequestPasswordResetHandler $requestReset): Response
    {
        $form = $this->createForm(PasswordForgotType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->mailSettings->canSendSecretLinks()) {
            /** @var array{email: string} $data */
            $data = $form->getData();

            if (!$this->adminResetLimiter->create($this->key($request->getClientIp() ?? ''))->consume()->isAccepted()) {
                throw new TooManyRequestsHttpException();
            }

            // Too many mails for one address are dropped in silence, or the
            // answer would tell which addresses have an account.
            if ($this->adminResetAddressLimiter->create($this->key(mb_strtolower($data['email'])))->consume()->isAccepted()) {
                $requestReset(new RequestPasswordReset($data['email']));
            }

            $this->addFlash('success', 'reset.flash.requested');

            return $this->redirectToRoute('admin_login');
        }

        return $this->render('admin/password/forgot.html.twig', [
            'form' => $form,
            'available' => $this->mailSettings->canSendSecretLinks(),
        ]);
    }

    #[Route('/reset/{token}', name: 'admin_password_reset', requirements: ['token' => '[A-Za-z0-9_-]{43,64}'], methods: ['GET', 'POST'])]
    public function reset(
        string $token,
        Request $request,
        ResetPasswordHandler $resetPassword,
        TranslatorInterface $translator,
    ): Response {
        if (!$resetPassword->accepts($token)) {
            return $this->render('admin/password/expired.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND));
        }

        $form = $this->createForm(PasswordResetType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{newPassword: string} $data */
            $data = $form->getData();

            try {
                $resetPassword(new ResetPassword($token, $data['newPassword']));
                $this->addFlash('success', 'reset.flash.done');

                return $this->redirectToRoute('admin_login');
            } catch (NotFound) {
                return $this->render('admin/password/expired.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND));
            } catch (ApplicationError $error) {
                $form->addError(new FormError($translator->trans(UserMessage::keyFor($error))));
            }
        }

        return $this->render('admin/password/reset.html.twig', ['form' => $form]);
    }

    /**
     * Never the address itself: limiter states lie in the cache folder.
     */
    private function key(string $value): string
    {
        return hash_hmac('sha256', $value, $this->secret);
    }
}
