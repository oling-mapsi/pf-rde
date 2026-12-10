<?php

declare(strict_types=1);

namespace App\Application\Request\Service;

use Doctrine\DBAL\Connection;

final class RequestStatisticsService
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return list<array{metricKey: string, scope: string, valueInteger: ?int, valueNumeric: ?string}> */
    public function metrics(): array
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
            WITH requests AS (
                SELECT 'agent' AS channel, status, submitted_at, processed_at FROM agent_request
                UNION ALL
                SELECT CASE WHEN requester_id IS NULL THEN 'public' ELSE 'professional' END, status, submitted_at, processed_at FROM external_resource_request
            )
            SELECT
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE status IN ('submitted', 'acknowledged')) AS received,
                COUNT(*) FILTER (WHERE status IN ('in_review', 'processing', 'on_hold')) AS in_progress,
                COUNT(*) FILTER (WHERE status IN ('processed', 'rejected', 'archived')) AS treated,
                COUNT(*) FILTER (WHERE channel = 'public') AS public_count,
                COUNT(*) FILTER (WHERE channel = 'professional') AS professional_count,
                COUNT(*) FILTER (WHERE channel = 'agent') AS agent_count,
                COUNT(*) FILTER (WHERE submitted_at >= date_trunc('month', CURRENT_DATE)) AS current_month,
                COUNT(*) FILTER (WHERE submitted_at >= date_trunc('year', CURRENT_DATE)) AS current_year,
                AVG(EXTRACT(EPOCH FROM (processed_at - submitted_at)) / 3600) FILTER (WHERE processed_at IS NOT NULL) AS average_hours
            FROM requests
            SQL);

        $integer = static fn (mixed $value): int => (int) $value;
        $metrics = [
            $this->item('Demandes reçues', 'métier', $integer($row['total'] ?? 0)),
            $this->item('À prendre en charge', 'métier', $integer($row['received'] ?? 0)),
            $this->item('En cours', 'métier', $integer($row['in_progress'] ?? 0)),
            $this->item('Traitées', 'métier', $integer($row['treated'] ?? 0)),
            $this->item('Grand public', 'canal', $integer($row['public_count'] ?? 0)),
            $this->item('Professionnels', 'canal', $integer($row['professional_count'] ?? 0)),
            $this->item('Agents', 'canal', $integer($row['agent_count'] ?? 0)),
            $this->item('Mois en cours', 'période', $integer($row['current_month'] ?? 0)),
            $this->item('Année en cours', 'période', $integer($row['current_year'] ?? 0)),
        ];
        if ($row !== false && $row['average_hours'] !== null) {
            $metrics[] = [
                'metricKey' => 'Délai moyen de réponse (heures)',
                'scope' => 'métier',
                'valueInteger' => null,
                'valueNumeric' => number_format((float) $row['average_hours'], 1, '.', ''),
            ];
        }

        return $metrics;
    }

    /** @return array{metricKey: string, scope: string, valueInteger: int, valueNumeric: null} */
    private function item(string $label, string $scope, int $value): array
    {
        return ['metricKey' => $label, 'scope' => $scope, 'valueInteger' => $value, 'valueNumeric' => null];
    }
}
