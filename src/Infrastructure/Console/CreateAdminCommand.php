<?php

declare(strict_types=1);

namespace Fotokoha\Infrastructure\Console;

use Fotokoha\Application\Exception\ApplicationError;
use Fotokoha\Application\UseCase\Admin\RegisterAdmin;
use Fotokoha\Application\UseCase\Admin\RegisterAdminHandler;
use Fotokoha\Domain\Shared\InvalidValue;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * For development and for hosts that do offer a console. On plain
 * webspace the web installer creates the first admin instead.
 */
#[AsCommand('fotokoha:admin:create', 'Creates an admin account')]
final readonly class CreateAdminCommand
{
    public function __construct(private RegisterAdminHandler $registerAdmin)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('E-mail address of the new admin')] string $email,
    ): int {
        $password = $io->askHidden('Password (at least 12 characters)');

        if (!\is_string($password)) {
            $io->error('A password is required.');

            return Command::FAILURE;
        }

        try {
            ($this->registerAdmin)(new RegisterAdmin($email, $password));
        } catch (InvalidValue|ApplicationError $error) {
            $io->error($error->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Admin "%s" created.', $email));

        return Command::SUCCESS;
    }
}
