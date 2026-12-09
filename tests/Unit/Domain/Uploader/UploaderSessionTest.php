<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Domain\Uploader;

use Fotokoha\Domain\Event\EventId;
use Fotokoha\Domain\Event\RightsDeclaration;
use Fotokoha\Domain\Shared\ByteSize;
use Fotokoha\Domain\Shared\FolderName;
use Fotokoha\Domain\Shared\LimitExceeded;
use Fotokoha\Domain\Shared\LimitScope;
use Fotokoha\Domain\Uploader\ConsentRecord;
use Fotokoha\Domain\Uploader\DisplayName;
use Fotokoha\Domain\Uploader\SessionTokenHash;
use Fotokoha\Domain\Uploader\UploaderSession;
use Fotokoha\Domain\Uploader\UploaderSessionId;
use PHPUnit\Framework\TestCase;

final class UploaderSessionTest extends TestCase
{
    private const TOKEN = 'q7Zr0mW1c9Xb4Tn8Lk2Jh6Gf3Ds5Aa0Pp9Oo8Ii7Uu6';

    public function testRecordsWhoAgreedToWhichWordingAndWhen(): void
    {
        $session = self::session();

        self::assertSame('Anna Müller', $session->displayName()->value);
        self::assertSame('anna-mueller_7f3a', $session->folder()->value);
        self::assertTrue($session->attributionRequested());
        self::assertSame(3, $session->consent()->declaration->version);
        self::assertSame('Third wording.', $session->consent()->declaration->text);
        self::assertEquals(new \DateTimeImmutable('2026-12-07 18:30:00 UTC'), $session->consent()->givenAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-07 18:30:05 UTC'), $session->startedAt());
        self::assertSame('018f4e2a-7b1c-7d3e-9a4f-1234567890ab', $session->eventId()->value);
        self::assertSame('018f4e2a-7b1c-7d3e-9a4f-0000000000aa', $session->id()->value);
    }

    public function testConsentKeepsItsWordingWhenTheDeclarationIsRevisedLater(): void
    {
        $declaration = RightsDeclaration::initial('First wording.');
        $consent = ConsentRecord::to($declaration, new \DateTimeImmutable('2026-12-07 18:30:00 UTC'));

        $declaration->revised('Second wording.');

        self::assertSame('First wording.', $consent->declaration->text);
        self::assertSame(1, $consent->declaration->version);
    }

    public function testIsRecognisedOnlyByItsOwnToken(): void
    {
        $session = self::session();

        self::assertTrue($session->isAuthenticatedBy(self::TOKEN));
        self::assertFalse($session->isAuthenticatedBy(strrev(self::TOKEN)));
        self::assertSame(hash('sha256', self::TOKEN), $session->tokenHash()->value);
    }

    public function testMayHoldUpToTenGibibytes(): void
    {
        $session = self::session();

        $session->assertHasRoomFor(ByteSize::fromGibibytes(8), ByteSize::fromGibibytes(2));

        try {
            $session->assertHasRoomFor(ByteSize::fromGibibytes(10), ByteSize::fromBytes(1));
            self::fail('The session limit was not enforced.');
        } catch (LimitExceeded $exception) {
            self::assertSame(LimitScope::Session, $exception->scope);
            self::assertSame(10 * 1024 ** 3, $exception->limit->maximum->bytes);
        }
    }

    private static function session(): UploaderSession
    {
        return UploaderSession::start(
            UploaderSessionId::fromString('018f4e2a-7b1c-7d3e-9a4f-0000000000aa'),
            EventId::fromString('018f4e2a-7b1c-7d3e-9a4f-1234567890ab'),
            DisplayName::fromString('Anna Müller'),
            FolderName::forUploader('Anna Müller', '7f3a'),
            SessionTokenHash::fromToken(self::TOKEN),
            true,
            ConsentRecord::to(
                RightsDeclaration::restore('Third wording.', 3),
                new \DateTimeImmutable('2026-12-07 18:30:00 UTC'),
            ),
            new \DateTimeImmutable('2026-12-07 18:30:05 UTC'),
        );
    }
}
