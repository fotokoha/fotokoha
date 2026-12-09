<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Http\Controller\Admin;

use Fotokoha\Application\Exception\ApplicationError;
use Fotokoha\Application\Port\AdminRepository;
use Fotokoha\Application\UseCase\Admin\ChangeAdminPassword;
use Fotokoha\Application\UseCase\Admin\ChangeAdminPasswordHandler;
use Fotokoha\Application\UseCase\Admin\RegisterAdmin;
use Fotokoha\Application\UseCase\Admin\RegisterAdminHandler;
use Fotokoha\Application\UseCase\Admin\RemoveAdmin;
use Fotokoha\Application\UseCase\Admin\RemoveAdminHandler;
use Fotokoha\Application\UseCase\Admin\SetDigestSubscription;
use Fotokoha\Application\UseCase\Admin\SetDigestSubscriptionHandler;
use Fotokoha\Domain\Shared\InvalidValue;
use Fotokoha\Infrastructure\Http\Form\AdminCreateType;
use Fotokoha\Infrastructure\Http\Form\PasswordChangeType;
use Fotokoha\Infrastructure\Http\Security\AdminIdentity;
use Fotokoha\Infrastructure\Http\UserMessage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/accounts')]
final class AccountController extends AbstractController
{
    private const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[Route('', name: 'admin_accounts', methods: ['GET'])]
    public function list(AdminRepository $admins): Response
    {
        return $this->render('admin/account/list.html.twig', [
            'admins' => $admins->all(),
            'ownId' => $this->identity()->id,
        ]);
    }

    #[Route('/new', name: 'admin_account_new', methods: ['GET', 'POST'])]
    public function new(Request $request, RegisterAdminHandler $registerAdmin): Response
    {
        $form = $this->createForm(AdminCreateType::class, ['receivesDigest' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{email: string, password: string, receivesDigest: bool} $data */
            $data = $form->getData();

            try {
                $registerAdmin(new RegisterAdmin($data['email'], $data['password'], $data['receivesDigest']));
                $this->addFlash('success', 'account.flash.created');

                return $this->redirectToRoute('admin_accounts');
            } catch (InvalidValue|ApplicationError $error) {
                $form->addError(new FormError($this->translator->trans(UserMessage::keyFor($error))));
            }
        }

        return $this->render('admin/account/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}/digest', name: 'admin_account_digest', requirements: ['id' => self::UUID], methods: ['POST'])]
    public function digest(string $id, Request $request, SetDigestSubscriptionHandler $setSubscription): Response
    {
        $this->assertCsrf('account-digest', $request);

        try {
            $setSubscription(new SetDigestSubscription($id, $request->request->getBoolean('subscribed')));
            $this->addFlash('success', 'account.flash.saved');
        } catch (ApplicationError) {
            throw $this->createNotFoundException();
        }

        return $this->redirectToRoute('admin_accounts');
    }

    #[Route('/{id}/remove', name: 'admin_account_remove', requirements: ['id' => self::UUID], methods: ['POST'])]
    public function remove(string $id, Request $request, RemoveAdminHandler $removeAdmin): Response
    {
        $this->assertCsrf('account-remove', $request);

        try {
            $removeAdmin(new RemoveAdmin($id));
            $this->addFlash('success', 'account.flash.removed');
        } catch (ApplicationError $error) {
            $this->addFlash('error', UserMessage::keyFor($error));
        }

        return $this->redirectToRoute('admin_accounts');
    }

    #[Route('/password', name: 'admin_account_password', methods: ['GET', 'POST'])]
    public function password(Request $request, ChangeAdminPasswordHandler $changePassword): Response
    {
        $form = $this->createForm(PasswordChangeType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{newPassword: string} $data */
            $data = $form->getData();

            try {
                $changePassword(new ChangeAdminPassword($this->identity()->id, $data['newPassword']));
                // The changed hash ends this session on the next request.
                $this->addFlash('success', 'account.flash.password_changed');

                return $this->redirectToRoute('admin_login');
            } catch (ApplicationError $error) {
                $form->addError(new FormError($this->translator->trans(UserMessage::keyFor($error))));
            }
        }

        return $this->render('admin/account/password.html.twig', ['form' => $form]);
    }

    private function identity(): AdminIdentity
    {
        $user = $this->getUser();

        if (!$user instanceof AdminIdentity) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function assertCsrf(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
