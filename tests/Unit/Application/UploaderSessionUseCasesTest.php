<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Unit\Application;

use Fotokoha\Application\Exception\Conflict;
use Fotokoha\Application\Exception\ConsentRequired;
use Fotokoha\Application\Exception\NotFound;
use Fotokoha\Application\UseCase\Event\CloseEvent;
use Fotokoha\Application\UseCase\Event\CloseEventHandler;
use Fotokoha\Application\UseCase\Uploader\OpenUploadLink;
use Fotokoha\Application\UseCase\Uploader\OpenUploadLinkHandler;
use Fotokoha\Application\UseCase\Uploader\StartSession;
use Fotokoha\Application\UseCase\Uploader\StartSessionHandler;
use Fotokoha\Application\UseCase\Uploader\UploadLinkView;
use Fotokoha\Domain\Event\UploadsNotAccepted;
use Fotokoha\Domain\Shared\InvalidValue;

final class UploaderSessionUseCasesTest extends ApplicationTestCase
{
    public function testTheLinkShowsTheEvent(): void
    {
        $event = $this->createEvent();

        $view = $this->open($event->linkToken()->value);

        self::assertSame($event, $view->event);
        self::assertTrue($view->acceptingUploads);
        self::assertNull($view->resumableSession);
    }

    public function testAnUnknownOrMalformedLinkLeadsNowhere(): void
    {
        $this->createEvent();

        foreach (['LinkToken9999999999999', 'short', '../../etc/passwd'] as $linkToken) {
            try {
                $this->open($linkToken);
                self::fail('The link was accepted.');
            } catch (NotFound $exception) {
                self::assertEquals(NotFound::event(), $exception);
            }
        }
    }

    public function testTheLinkStillShowsAnExpiredEventButOffersNothing(): void
    {
        $event = $this->createEvent();
        $started = $this->startSession($event);
        $this->clock->set('2026-12-24 00:00');

        $view = $this->open($event->linkToken()->value, $started->sessionToken);

        self::assertFalse($view->acceptingUploads);
        self::assertNull($view->resumableSession);
    }

    public function testABrowserWithAnEarlierSessionCanContinue(): void
    {
        $event = $this->createEvent();
        $started = $this->startSession($event);

        $view = $this->open($event->linkToken()->value, $started->sessionToken);

        self::assertSame($started->session, $view->resumableSession);
    }

    public function testASessionOfAnotherEventIsNotOffered(): void
    {
        $summer = $this->createEvent('2026-12-05_sommerfest');
        $christmas = $this->createEvent('2026-12-12_weihnachtsfeier');
        $started = $this->startSession($summer);

        self::assertNull($this->open($christmas->linkToken()->value, $started->sessionToken)->resumableSession);
        self::assertNull($this->open($summer->linkToken()->value, 'not-a-session-token')->resumableSession);
        self::assertNull($this->open($summer->linkToken()->value, str_repeat('x', 43))->resumableSession);
    }

    public function testStartsASessionThatRecordsTheConsent(): void
    {
        $event = $this->createEvent();
        $this->tokens->willReturnShortIds('7f3a');
        $this->clock->set('2026-12-07 18:30');

        $started = $this->startSession($event, '  Anna   Müller ', attribution: true);
        $session = $started->session;

        self::assertSame('Anna Müller', $session->displayName()->value);
        self::assertSame('anna-mueller_7f3a', $session->folder()->value);
        self::assertTrue($session->attributionRequested());
        self::assertEquals($this->at('2026-12-07 18:30'), $session->consent()->givenAt);
        self::assertSame($event->rightsDeclaration(), $session->consent()->declaration);
        self::assertTrue($session->isAuthenticatedBy($started->sessionToken));
        self::assertSame($session, $this->sessions->ofId($session->id()));
    }

    public function testInventsAOneOffNameWhenNoneIsGiven(): void
    {
        $event = $this->createEvent();

        self::assertSame('gast-blauer-specht', $this->startSession($event, null)->session->displayName()->value);
        self::assertSame('gast-blauer-specht', $this->startSession($event, '   ')->session->displayName()->value);
    }

    public function testTwoSessionsOfTheSamePersonGetSeparateFoldersAndTokens(): void
    {
        $event = $this->createEvent();

        $first = $this->startSession($event, 'Anna Müller');
        $second = $this->startSession($event, 'Anna Müller');

        self::assertFalse($first->session->folder()->equals($second->session->folder()));
        self::assertNotSame($first->sessionToken, $second->sessionToken);
        self::assertFalse($second->session->isAuthenticatedBy($first->sessionToken));
    }

    public function testDrawsAnotherShortIdWhenTheFolderIsTaken(): void
    {
        $event = $this->createEvent();
        $this->tokens->willReturnShortIds('aaaa', 'aaaa', 'bbbb');

        $first = $this->startSession($event, 'Anna');
        $second = $this->startSession($event, 'Anna');

        self::assertSame('anna_aaaa', $first->session->folder()->value);
        self::assertSame('anna_bbbb', $second->session->folder()->value);
    }

    public function testGivesUpWhenNoFreeFolderCanBeFound(): void
    {
        $event = $this->createEvent();
        $this->tokens->willReturnShortIds(...array_fill(0, 11, 'aaaa'));
        $this->startSession($event, 'Anna');

        $this->expectExceptionObject(Conflict::noFreeFolderName());

        $this->startSession($event, 'Anna');
    }

    public function testThereIsNoSessionWithoutConsent(): void
    {
        $event = $this->createEvent();

        try {
            $this->startSessionHandler()(new StartSession($event->linkToken()->value, 'Anna', false, false));
            self::fail('A session was started without consent.');
        } catch (ConsentRequired) {
            self::assertSame([], $this->sessions->ofEvent($event->id()));
        }
    }

    public function testThereIsNoSessionAfterTheLinkHasExpired(): void
    {
        $event = $this->createEvent();
        $this->clock->set('2026-12-24 00:00');

        $this->expectExceptionObject(UploadsNotAccepted::becauseExpired());

        $this->startSession($event);
    }

    public function testThereIsNoSessionForAClosedEvent(): void
    {
        $event = $this->createEvent();
        (new CloseEventHandler($this->events))(new CloseEvent($event->id()->value));

        $this->expectExceptionObject(UploadsNotAccepted::becauseClosed());

        $this->startSession($event);
    }

    public function testThereIsNoSessionForAnUnknownLink(): void
    {
        foreach (['LinkToken9999999999999', 'bad token'] as $linkToken) {
            try {
                $this->startSessionHandler()(new StartSession($linkToken, 'Anna', true, false));
                self::fail('A session was started for an unknown link.');
            } catch (NotFound $exception) {
                self::assertEquals(NotFound::event(), $exception);
            }
        }
    }

    public function testRejectsANameWithControlCharacters(): void
    {
        $event = $this->createEvent();

        $this->expectException(InvalidValue::class);

        $this->startSession($event, "Anna\nMüller");
    }

    private function open(string $linkToken, ?string $sessionToken = null): UploadLinkView
    {
        return (new OpenUploadLinkHandler($this->events, $this->access, $this->clock))(
            new OpenUploadLink($linkToken, $sessionToken),
        );
    }

    private function startSessionHandler(): StartSessionHandler
    {
        return new StartSessionHandler(
            $this->events,
            $this->sessions,
            $this->ids,
            $this->tokens,
            $this->names,
            $this->clock,
        );
    }
}
