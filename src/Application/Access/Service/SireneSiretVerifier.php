<?php

declare(strict_types=1);

namespace App\Application\Access\Service;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class SireneSiretVerifier
{
    private const PUBLIC_DIRECTORY_URL = 'https://recherche-entreprises.api.gouv.fr/search';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly bool $enabled,
        private readonly string $endpointTemplate,
        private readonly string $apiToken,
        private readonly float $timeoutSeconds = 8.0,
    ) {
    }

    public function validate(string $rawSiret): SiretValidationResult
    {
        $normalizedSiret = preg_replace('/\D+/', '', $rawSiret) ?? '';

        if ($normalizedSiret === '' || strlen($normalizedSiret) !== 14) {
            return SiretValidationResult::failure($normalizedSiret, 'Le SIRET doit contenir exactement 14 chiffres.');
        }

        if (!$this->isLuhnValid($normalizedSiret)) {
            return SiretValidationResult::failure($normalizedSiret, 'Le SIRET est invalide (clé de contrôle incorrecte).');
        }

        if (!$this->enabled) {
            return SiretValidationResult::failure(
                $normalizedSiret,
                'La vérification SIRENE est indisponible. Contactez le support.'
            );
        }

        if (trim($this->apiToken) === '') {
            return $this->validateWithPublicDirectory($normalizedSiret);
        }

        $endpointTemplate = str_replace(
            '/entreprises/sirene/V3.11/',
            '/api-sirene/3.11/',
            $this->endpointTemplate,
        );
        $url = str_replace('{siret}', $normalizedSiret, $endpointTemplate);

        try {
            $response = $this->httpClient->request('GET', $url, [
                'headers' => [
                    'Accept' => 'application/json',
                    'X-INSEE-Api-Key-Integration' => $this->apiToken,
                ],
                'timeout' => max(1.0, $this->timeoutSeconds),
            ]);

            $status = $response->getStatusCode();
            $payload = $response->toArray(false);

            if ($status === 404) {
                return SiretValidationResult::failure($normalizedSiret, 'SIRET introuvable dans la base SIRENE.');
            }

            if ($status >= 400) {
                $this->logger->warning('SIRENE verification failed', [
                    'siret' => $normalizedSiret,
                    'status' => $status,
                    'payload' => is_array($payload) ? $payload : null,
                ]);

                return SiretValidationResult::failure(
                    $normalizedSiret,
                    'Impossible de vérifier le SIRET sur SIRENE. Réessayez plus tard.'
                );
            }

            $companyName = $this->extractCompanyName(is_array($payload) ? $payload : []);
            $postalAddress = $this->extractPostalAddress(is_array($payload) ? $payload : []);

            return SiretValidationResult::success($normalizedSiret, $companyName, $postalAddress);
        } catch (TransportExceptionInterface|DecodingExceptionInterface $exception) {
            $this->logger->error('SIRENE verification request failed', [
                'siret' => $normalizedSiret,
                'message' => $exception->getMessage(),
            ]);

            return SiretValidationResult::failure(
                $normalizedSiret,
                'Service SIRENE temporairement indisponible. Réessayez plus tard.'
            );
        }
    }

    private function validateWithPublicDirectory(string $normalizedSiret): SiretValidationResult
    {
        try {
            $response = $this->httpClient->request('GET', self::PUBLIC_DIRECTORY_URL, [
                'headers' => ['Accept' => 'application/json'],
                'query' => [
                    'q' => $normalizedSiret,
                    'per_page' => 1,
                ],
                'timeout' => max(1.0, $this->timeoutSeconds),
            ]);
            $status = $response->getStatusCode();
            $payload = $response->toArray(false);

            if ($status >= 400) {
                return SiretValidationResult::failure(
                    $normalizedSiret,
                    'Impossible de vérifier le SIRET. Réessayez plus tard.'
                );
            }

            $results = is_array($payload) ? ($payload['results'] ?? null) : null;
            $company = is_array($results) ? ($results[0] ?? null) : null;
            if (!is_array($company)) {
                return SiretValidationResult::failure(
                    $normalizedSiret,
                    'SIRET introuvable dans l’Annuaire des Entreprises.'
                );
            }

            $establishment = $this->findPublicDirectoryEstablishment($company, $normalizedSiret);
            if ($establishment === null) {
                return SiretValidationResult::failure(
                    $normalizedSiret,
                    'SIRET introuvable dans l’Annuaire des Entreprises.'
                );
            }

            $companyName = $this->stringValue($company['nom_complet'] ?? null)
                ?? $this->stringValue($company['nom_raison_sociale'] ?? null);
            $postalAddress = $this->stringValue($establishment['adresse'] ?? null);

            return SiretValidationResult::success($normalizedSiret, $companyName, $postalAddress);
        } catch (TransportExceptionInterface|DecodingExceptionInterface $exception) {
            $this->logger->error('Public company directory request failed', [
                'siret' => $normalizedSiret,
                'message' => $exception->getMessage(),
            ]);

            return SiretValidationResult::failure(
                $normalizedSiret,
                'Service de vérification des entreprises temporairement indisponible. Réessayez plus tard.'
            );
        }
    }

    /**
     * @param array<string, mixed> $company
     *
     * @return array<string, mixed>|null
     */
    private function findPublicDirectoryEstablishment(array $company, string $normalizedSiret): ?array
    {
        $headOffice = $company['siege'] ?? null;
        if (is_array($headOffice) && ($headOffice['siret'] ?? null) === $normalizedSiret) {
            return $headOffice;
        }

        $matchingEstablishments = $company['matching_etablissements'] ?? null;
        if (!is_array($matchingEstablishments)) {
            return null;
        }

        foreach ($matchingEstablishments as $establishment) {
            if (is_array($establishment) && ($establishment['siret'] ?? null) === $normalizedSiret) {
                return $establishment;
            }
        }

        return null;
    }

    private function isLuhnValid(string $value): bool
    {
        $sum = 0;
        $shouldDouble = false;

        for ($index = strlen($value) - 1; $index >= 0; --$index) {
            $digit = (int) $value[$index];
            if ($shouldDouble) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }

            $sum += $digit;
            $shouldDouble = !$shouldDouble;
        }

        return $sum % 10 === 0;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function extractCompanyName(array $payload): ?string
    {
        $etablissement = $payload['etablissement'] ?? null;
        if (!is_array($etablissement)) {
            return null;
        }

        $uniteLegale = $etablissement['uniteLegale'] ?? null;
        if (!is_array($uniteLegale)) {
            return null;
        }

        $nameCandidates = [
            $uniteLegale['denominationUniteLegale'] ?? null,
            $uniteLegale['denominationUsuelle1UniteLegale'] ?? null,
            $uniteLegale['nomUniteLegale'] ?? null,
            $uniteLegale['nomUsageUniteLegale'] ?? null,
        ];

        foreach ($nameCandidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function extractPostalAddress(array $payload): ?string
    {
        $etablissement = $payload['etablissement'] ?? null;
        if (!is_array($etablissement)) {
            return null;
        }

        $address = $etablissement['adresseEtablissement'] ?? null;
        if (!is_array($address)) {
            return null;
        }

        $street = implode(' ', array_filter([
            $this->stringValue($address['numeroVoieEtablissement'] ?? null),
            $this->stringValue($address['indiceRepetitionEtablissement'] ?? null),
            $this->stringValue($address['typeVoieEtablissement'] ?? null),
            $this->stringValue($address['libelleVoieEtablissement'] ?? null),
        ]));
        $city = implode(' ', array_filter([
            $this->stringValue($address['codePostalEtablissement'] ?? null),
            $this->stringValue($address['libelleCommuneEtablissement'] ?? null)
                ?? $this->stringValue($address['libelleCommuneEtrangerEtablissement'] ?? null),
        ]));

        $lines = array_filter([
            $this->stringValue($address['complementAdresseEtablissement'] ?? null),
            $street !== '' ? $street : null,
            $this->stringValue($address['distributionSpecialeEtablissement'] ?? null),
            $city !== '' ? $city : null,
        ]);

        return $lines !== [] ? implode("\n", $lines) : null;
    }

    private function stringValue(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
