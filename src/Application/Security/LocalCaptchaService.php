<?php

declare(strict_types=1);

namespace App\Application\Security;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

final class LocalCaptchaService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly RequestStack $requestStack,
        private readonly SecurityConfigurationService $configuration,
        #[Autowire('%kernel.secret%')]
        private readonly string $applicationSecret,
    ) {
    }

    /** @return array{enabled: bool, token: string, salt: string, difficulty: int, expiresAt: string} */
    public function create(string $scope): array
    {
        $this->assertScope($scope);
        if (!$this->configuration->isCaptchaEnabled()) {
            return ['enabled' => false, 'token' => 'disabled', 'salt' => '', 'difficulty' => 0, 'expiresAt' => ''];
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $expiresAt = $now->modify(sprintf('+%d seconds', $this->configuration->captchaTtlSeconds()));
        $token = Uuid::v7()->toRfc4122();
        $salt = bin2hex(random_bytes(24));
        $difficulty = $this->configuration->captchaDifficulty();
        $this->connection->insert('captcha_challenge', [
            'uuid' => $token,
            'scope' => $scope,
            'session_hash' => $this->sessionHash(),
            'salt' => $salt,
            'difficulty' => $difficulty,
            'created_at' => $now->format('Y-m-d H:i:s'),
            'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
            'consumed_at' => null,
            'consumed_submission_hash' => null,
        ]);
        $this->cleanupOccasionally();

        return [
            'enabled' => true,
            'token' => $token,
            'salt' => $salt,
            'difficulty' => $difficulty,
            'expiresAt' => $expiresAt->format(DATE_ATOM),
        ];
    }

    public function validate(string $scope, mixed $submittedValue, ?string $submissionToken = null): ?string
    {
        $this->assertScope($scope);
        if (!$this->configuration->isCaptchaEnabled()) {
            return null;
        }

        $value = is_string($submittedValue) ? trim($submittedValue) : '';
        if ($value === '' || !str_contains($value, ':')) {
            return 'La vérification anti-robot est absente. Rechargez la page puis réessayez.';
        }
        [$token, $nonce] = explode(':', $value, 2);
        if (!Uuid::isValid($token) || $nonce === '' || strlen($nonce) > 12 || !ctype_digit($nonce)) {
            return 'La vérification anti-robot est invalide. Rechargez la page puis réessayez.';
        }

        $challenge = $this->connection->fetchAssociative(
            'SELECT salt, difficulty, expires_at, consumed_at, consumed_submission_hash FROM captcha_challenge WHERE uuid = :uuid AND scope = :scope AND session_hash = :session_hash',
            ['uuid' => $token, 'scope' => $scope, 'session_hash' => $this->sessionHash()],
        );
        if ($challenge === false) {
            return 'Cette vérification anti-robot ne correspond pas à votre session.';
        }
        if ($challenge['consumed_at'] !== null) {
            if ($submissionToken !== null && hash_equals((string) $challenge['consumed_submission_hash'], $this->submissionHash($submissionToken))) {
                return null;
            }

            return 'Cette vérification anti-robot a déjà été utilisée. Une nouvelle vérification est proposée.';
        }
        $expiresAt = new \DateTimeImmutable((string) $challenge['expires_at'], new \DateTimeZone('UTC'));
        if ($expiresAt <= new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
            return 'La vérification anti-robot a expiré. Une nouvelle vérification est proposée.';
        }
        if (!$this->hasLeadingZeroBits(hash('sha256', $challenge['salt'].':'.$nonce, true), (int) $challenge['difficulty'])) {
            return 'La vérification anti-robot est incorrecte. Une nouvelle vérification est proposée.';
        }

        $consumed = $this->connection->executeStatement(
            "UPDATE captcha_challenge SET consumed_at = CURRENT_TIMESTAMP AT TIME ZONE 'UTC', consumed_submission_hash = :submission_hash WHERE uuid = :uuid AND consumed_at IS NULL AND expires_at > CURRENT_TIMESTAMP AT TIME ZONE 'UTC'",
            ['uuid' => $token, 'submission_hash' => $submissionToken !== null ? $this->submissionHash($submissionToken) : null],
        );

        return $consumed === 1 ? null : 'Cette vérification anti-robot a déjà été utilisée ou a expiré.';
    }

    private function sessionHash(): string
    {
        $session = $this->requestStack->getCurrentRequest()?->getSession();
        if ($session === null) {
            throw new \LogicException('Une session est requise pour le CAPTCHA.');
        }
        if (!$session->isStarted()) {
            $session->start();
        }

        return hash_hmac('sha256', $session->getId(), $this->applicationSecret);
    }

    private function hasLeadingZeroBits(string $hash, int $difficulty): bool
    {
        $wholeBytes = intdiv($difficulty, 8);
        for ($index = 0; $index < $wholeBytes; ++$index) {
            if (ord($hash[$index]) !== 0) {
                return false;
            }
        }
        $remainingBits = $difficulty % 8;

        return $remainingBits === 0 || (ord($hash[$wholeBytes]) >> (8 - $remainingBits)) === 0;
    }

    private function submissionHash(string $submissionToken): string
    {
        return hash_hmac('sha256', $submissionToken, $this->applicationSecret);
    }

    private function cleanupOccasionally(): void
    {
        if (random_int(1, 100) === 1) {
            $this->connection->executeStatement("DELETE FROM captcha_challenge WHERE expires_at < (CURRENT_TIMESTAMP AT TIME ZONE 'UTC') - INTERVAL '1 day'");
        }
    }

    private function assertScope(string $scope): void
    {
        if (preg_match('/^[a-z0-9_.-]{1,64}$/', $scope) !== 1) {
            throw new \InvalidArgumentException('Périmètre CAPTCHA invalide.');
        }
    }
}
