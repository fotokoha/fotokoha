<?php

declare(strict_types=1);

namespace Fotokoha\Tests\Functional;

use Fotokoha\Tests\Functional\Uploader\UploaderScenario;
use Fotokoha\Tests\Support\OverridesEnv;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AboutPageTest extends WebTestCase
{
    use OverridesEnv;
    use ResetsState;
    use UploaderScenario;

    private const PROJECT = 'https://github.com/fotokoha/fotokoha';

    public function testUploadersAndAdminsFindTheNameAndTheProjectInTheFooter(): void
    {
        $client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::resetDatabaseAndLimiters();

        foreach ([self::createEventLink(), '/admin/login', '/'] as $address) {
            $client->request('GET', $address);
            self::assertResponseIsSuccessful($address);
            self::assertSelectorExists('.site-footer a[href="/about"]', $address);
            self::assertSame(
                'noopener noreferrer',
                $client->getCrawler()->filter('.site-footer a[href="'.self::PROJECT.'"]')->attr('rel'),
                $address,
            );
        }

        $client->clickLink('Was bedeutet Fotokoha?');
        self::assertSelectorCount(1, 'h1');
        self::assertSelectorTextContains('h1', 'Was bedeutet Fotokoha?');
        self::assertSelectorTextContains('main', 'te reo Māori');
        self::assertSelectorExists('main a[href="'.self::PROJECT.'"]');
    }

    public function testAnEnglishVisitorReadsItInEnglish(): void
    {
        $client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);

        $client->request('GET', '/about');

        self::assertSelectorTextContains('h1', 'What does Fotokoha mean?');
        self::assertSelectorTextContains('main', 'A koha is a gift');
    }

    public function testThePageIsThereBeforeTheInstallationToo(): void
    {
        $this->setEnv('APP_INSTALLED', '0');
        $client = static::createClient(server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);

        $client->request('GET', '/about');

        self::assertResponseIsSuccessful();
    }
}
