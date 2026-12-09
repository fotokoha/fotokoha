<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Integration\Persistence;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Fotokoha\Domain\Admin\AdminUser;
use Fotokoha\Domain\Admin\AdminUserId;
use Fotokoha\Domain\Admin\EmailAddress;
use Fotokoha\Infrastructure\Persistence\AppState\DoctrineAppStateStore;
use Fotokoha\Infrastructure\Persistence\Repository\DoctrineAdminRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

final class AdminAndStatePersistenceTest extends DatabaseTestCase
{
    private DoctrineAdminRepository $admins;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admins = new DoctrineAdminRepository($this->entityManager);
    }

    public function testAnAdminSurvivesTheRoundTripAndChanges(): void
    {
        $admin = self::admin(1, 'vorstand@verein.example');
        $this->admins->save($admin);
        $this->forgetLoadedObjects();

        $loaded = $this->admins->ofId($admin->id());

        self::assertNotNull($loaded);
        self::assertSame('vorstand@verein.example', $loaded->email()->value);
        self::assertSame('$argon2id$stored-hash', $loaded->passwordHash());
        self::assertTrue($loaded->receivesDigest());

        $loaded->unsubscribeFromDigest();
        $loaded->changePasswordHash('$argon2id$new-hash');
        $this->admins->save($loaded);
        $this->forgetLoadedObjects();

        $reloaded = $this->admins->ofEmail(EmailAddress::fromString('Vorstand@Verein.example'));

        self::assertFalse($reloaded?->receivesDigest());
        self::assertSame('$argon2id$new-hash', $reloaded->passwordHash());
    }

    public function testListsAndRemovesAdmins(): void
    {
        $first = self::admin(1, 'vorstand@verein.example');
        $this->admins->save($first);
        $this->admins->save(self::admin(2, 'kasse@verein.example'));

        self::assertSame(
            ['kasse@verein.example', 'vorstand@verein.example'],
            array_map(static fn (AdminUser $admin): string => $admin->email()->value, $this->admins->all()),
        );

        $this->admins->remove($first);
        $this->forgetLoadedObjects();

        self::assertNull($this->admins->ofId($first->id()));
        self::assertNull($this->admins->ofEmail(EmailAddress::fromString('vorstand@verein.example')));
        self::assertCount(1, $this->admins->all());
    }

    public function testTheDatabaseRefusesASecondAdminWithTheSameEmail(): void
    {
        $this->admins->save(self::admin(1, 'vorstand@verein.example'));

        $this->expectException(UniqueConstraintViolationException::class);

        $this->admins->save(self::admin(2, 'vorstand@verein.example'));
    }

    public function testAppStateRemembersAndOverwritesValues(): void
    {
        $state = new DoctrineAppStateStore($this->entityManager);

        self::assertNull($state->get('digest.covered_until'));

        $state->set('digest.covered_until', '2026-12-06T22:00:00+01:00');
        $state->set('other', 'x');
        $state->set('digest.covered_until', '2026-12-07T22:00:00+01:00');
        $this->forgetLoadedObjects();

        self::assertSame('2026-12-07T22:00:00+01:00', $state->get('digest.covered_until'));
        self::assertSame('x', $state->get('other'));
    }

    public function testTheMigrationsProduceExactlyTheMappedSchema(): void
    {
        self::assertNotNull(self::$kernel);
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        $exitCode = $application->run(new ArrayInput(['command' => 'doctrine:schema:validate']), $output);

        self::assertSame(0, $exitCode, $output->fetch());
    }

    /**
     * Production warms up proxies for every mapped class. On PHP 8.2 and
     * 8.3 that fails for final classes, which the dev and test environments
     * never notice.
     */
    public function testProxiesCanBeGeneratedForEveryMappedClass(): void
    {
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();

        $generated = $this->entityManager->getProxyFactory()->generateProxyClasses($metadata);

        self::assertGreaterThanOrEqual(6, $generated);
    }

    private static function admin(int $number, string $email): AdminUser
    {
        return AdminUser::register(
            AdminUserId::fromString(self::uuid(400 + $number)),
            EmailAddress::fromString($email),
            '$argon2id$stored-hash',
            true,
        );
    }
}
