<?php

declare(strict_types=1);

namespace App\Application\Security;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class PersistentRateLimiter
{
    public function __construct(
        private readonly Connection $connection,
        private readonly SecurityConfigurationService $configuration,
        #[Autowire('%kernel.secret%')]
        private readonly string $applicationSecret,
    ) {
    }

    public function consume(string $scope, string $identifier, int $limit, int $windowSeconds): RateLimitDecision
    {
        if (!$this->configuration->isRateLimitEnabled()) {
            return new RateLimitDecision(true, $limit, 0);
        }

        $key = hash_hmac('sha256', $scope.'|'.$identifier, $this->applicationSecret);
        $expiresAt = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify(sprintf('+%d seconds', $windowSeconds))
            ->format('Y-m-d H:i:s');
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                INSERT INTO security_rate_limit (limiter_key, scope, hits, window_expires_at, updated_at)
                VALUES (:limiter_key, :scope, 1, :window_expires_at, CURRENT_TIMESTAMP AT TIME ZONE 'UTC')
                ON CONFLICT (limiter_key) DO UPDATE SET
                    hits = CASE WHEN security_rate_limit.window_expires_at <= CURRENT_TIMESTAMP AT TIME ZONE 'UTC' THEN 1 ELSE security_rate_limit.hits + 1 END,
                    window_expires_at = CASE WHEN security_rate_limit.window_expires_at <= CURRENT_TIMESTAMP AT TIME ZONE 'UTC' THEN EXCLUDED.window_expires_at ELSE security_rate_limit.window_expires_at END,
                    updated_at = CURRENT_TIMESTAMP AT TIME ZONE 'UTC'
                RETURNING hits, window_expires_at
                SQL,
            ['limiter_key' => $key, 'scope' => $scope, 'window_expires_at' => $expiresAt],
        );
        if ($row === false) {
            throw new \RuntimeException('Le compteur de sécurité n’a pas pu être mis à jour.');
        }

        $hits = (int) $row['hits'];
        $retryAfter = max(1, (new \DateTimeImmutable((string) $row['window_expires_at']))->getTimestamp() - time());
        $this->cleanupOccasionally();

        return new RateLimitDecision($hits <= $limit, max(0, $limit - $hits), $hits <= $limit ? 0 : $retryAfter);
    }

    private function cleanupOccasionally(): void
    {
        if (random_int(1, 100) === 1) {
            $this->connection->executeStatement("DELETE FROM security_rate_limit WHERE window_expires_at < (CURRENT_TIMESTAMP AT TIME ZONE 'UTC') - INTERVAL '1 day'");
        }
    }
}
