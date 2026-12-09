<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicPagesTest extends WebTestCase
{
    public function testLoginPageIsReachable(): void
    {
        $client = static::createClient();
        $client->request('GET', '/connexion');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Connexion espace privé');
    }

    public function testExternalRegistrationPageIsReachable(): void
    {
        $client = static::createClient();
        $client->request('GET', '/inscription');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Créer un compte externe');
        self::assertSelectorCount(2, 'input[name$="[accountType]"]');
        self::assertSelectorExists('[data-external-registration-target="professionalField"]');
        self::assertSelectorExists('input[data-external-registration-target="siret"]');
        self::assertSelectorExists('input[name$="[privacyNoticeAccepted]"]');
        self::assertSelectorTextContains('.form-row--consent', 'Durée de conservation');
    }

    public function testContactPageIsReachable(): void
    {
        $client = static::createClient();
        $client->request('GET', '/contact');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');
    }
}
