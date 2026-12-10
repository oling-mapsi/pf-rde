<?php

declare(strict_types=1);

namespace App\Application\Common\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Uid\Uuid;

final class FormSubmissionGuardService
{
    public const FIELD_NAME = '_submissionToken';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function token(FormInterface $form): string
    {
        $token = trim((string) $form->get(self::FIELD_NAME)->getData());
        if (!Uuid::isValid($token)) {
            throw new \InvalidArgumentException('Jeton de soumission invalide.');
        }

        return $token;
    }

    public function claim(string $scope, string $token): FormSubmissionClaim
    {
        $this->assertIdentifiers($scope, $token);

        $inserted = $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO form_submission_guard (scope, token, status, created_at)
                VALUES (:scope, :token, 'processing', CURRENT_TIMESTAMP)
                ON CONFLICT (scope, token) DO NOTHING
                SQL,
            ['scope' => $scope, 'token' => $token],
        );

        if ($inserted === 1) {
            return new FormSubmissionClaim(true, false);
        }

        for ($attempt = 0; $attempt < 50; ++$attempt) {
            $existing = $this->connection->fetchAssociative(
                'SELECT status, result_reference FROM form_submission_guard WHERE scope = :scope AND token = :token',
                ['scope' => $scope, 'token' => $token],
            );
            if ($existing === false) {
                return $this->claim($scope, $token);
            }
            if ($existing['status'] === 'completed') {
                return new FormSubmissionClaim(false, true, $existing['result_reference'] ?: null);
            }
            usleep(100_000);
        }

        return new FormSubmissionClaim(false, false);
    }

    public function find(string $scope, string $token): ?FormSubmissionClaim
    {
        $this->assertIdentifiers($scope, $token);
        $existing = $this->connection->fetchAssociative(
            'SELECT status, result_reference FROM form_submission_guard WHERE scope = :scope AND token = :token',
            ['scope' => $scope, 'token' => $token],
        );
        if ($existing === false) {
            return null;
        }

        return new FormSubmissionClaim(
            false,
            $existing['status'] === 'completed',
            $existing['result_reference'] ?: null,
        );
    }

    public function complete(string $scope, string $token, ?string $resultReference = null): void
    {
        $this->assertIdentifiers($scope, $token);
        $this->connection->executeStatement(
            <<<'SQL'
                UPDATE form_submission_guard
                SET status = 'completed', result_reference = :reference, completed_at = CURRENT_TIMESTAMP
                WHERE scope = :scope AND token = :token AND status = 'processing'
                SQL,
            ['scope' => $scope, 'token' => $token, 'reference' => $resultReference],
        );
    }

    public function release(string $scope, string $token): void
    {
        $this->assertIdentifiers($scope, $token);
        $this->connection->executeStatement(
            "DELETE FROM form_submission_guard WHERE scope = :scope AND token = :token AND status = 'processing'",
            ['scope' => $scope, 'token' => $token],
        );
    }

    private function assertIdentifiers(string $scope, string $token): void
    {
        if (preg_match('/^[a-z0-9_.-]{1,64}$/', $scope) !== 1 || !Uuid::isValid($token)) {
            throw new \InvalidArgumentException('Identifiant de soumission invalide.');
        }
    }
}
