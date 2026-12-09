<?php

declare(strict_types=1);

namespace App\Tests\Application\Access;

use App\Application\Access\Service\SireneSiretVerifier;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SireneSiretVerifierTest extends TestCase
{
    public function testItReturnsCompanyNameAndPostalAddress(): void
    {
        $payload = json_encode([
            'etablissement' => [
                'uniteLegale' => [
                    'denominationUniteLegale' => 'SOCIETE EXEMPLE',
                ],
                'adresseEtablissement' => [
                    'numeroVoieEtablissement' => '12',
                    'typeVoieEtablissement' => 'RUE',
                    'libelleVoieEtablissement' => 'DE LA ROUTE',
                    'codePostalEtablissement' => '97122',
                    'libelleCommuneEtablissement' => 'BAIE-MAHAULT',
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $verifier = new SireneSiretVerifier(
            new MockHttpClient(new MockResponse($payload, ['http_code' => 200])),
            new NullLogger(),
            true,
            'https://api.example.test/siret/{siret}',
            'test-token',
        );

        $result = $verifier->validate('73282932000074');

        self::assertTrue($result->valid);
        self::assertSame('SOCIETE EXEMPLE', $result->companyName);
        self::assertSame("12 RUE DE LA ROUTE\n97122 BAIE-MAHAULT", $result->postalAddress);
    }

    public function testItUsesPublicDirectoryWhenNoInseeApiKeyIsConfigured(): void
    {
        $payload = json_encode([
            'results' => [[
                'nom_complet' => 'DIRECTION INTERMINISTERIELLE DU NUMERIQUE (DINUM)',
                'siege' => [
                    'siret' => '13002526500013',
                    'adresse' => '20 AVENUE DE SEGUR 75007 PARIS',
                ],
                'matching_etablissements' => [],
            ]],
        ], JSON_THROW_ON_ERROR);
        $verifier = new SireneSiretVerifier(
            new MockHttpClient(new MockResponse($payload, ['http_code' => 200])),
            new NullLogger(),
            true,
            'https://api.insee.fr/api-sirene/3.11/siret/{siret}',
            '',
        );

        $result = $verifier->validate('13002526500013');

        self::assertTrue($result->valid);
        self::assertSame('DIRECTION INTERMINISTERIELLE DU NUMERIQUE (DINUM)', $result->companyName);
        self::assertSame('20 AVENUE DE SEGUR 75007 PARIS', $result->postalAddress);
    }
}
