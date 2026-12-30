<?php

declare(strict_types=1);

namespace App\Application\Request\Service;

use App\Application\Notification\MailConfigurationService;
use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Access\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

final class RequestStatisticsService
{
    public const COMPLETED = ['processed', 'rejected', 'archived'];
    public const VIEWS = [
        'active' => 'À traiter',
        'overdue' => 'En retard',
        'mine' => 'Mes demandes',
        'unassigned' => 'Non assignées',
        'completed' => 'Terminées',
        'all' => 'Toutes',
    ];
    public const STAGES = [
        'received' => 'À prendre en charge',
        'processing' => 'En cours',
        'waiting' => 'En attente',
        'completed' => 'Terminées',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly MailConfigurationService $mailConfiguration,
    ) {
    }

    public function responseDelayHours(): int
    {
        return $this->mailConfiguration->settings()->getRequestResponseDelayHours();
    }

    public function overdueCutoff(int $hours): \DateTimeImmutable
    {
        return (new \DateTimeImmutable())->modify(sprintf('-%d hours', $hours));
    }

    /** @return array<string, string> */
    public function profiles(bool $internal): array
    {
        return $internal ? User::TYPE_LABELS : ExternalResourceRequest::REQUESTER_TYPE_LABELS;
    }

    public function report(?int $actorId): array
    {
        $hours = $this->responseDelayHours();
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            WITH requests AS (
                SELECT 'internal' AS queue, u.user_type AS profile, r.status, r.assigned_to_id, r.submitted_at, r.processed_at
                FROM agent_request r LEFT JOIN app_user u ON r.requester_id = u.id
                UNION ALL
                SELECT 'external', requester_type, status, assigned_to_id, submitted_at, processed_at FROM external_resource_request
            )
            SELECT queue, profile, status,
                COUNT(*) AS volume,
                COUNT(*) FILTER (WHERE assigned_to_id IS NULL) AS unassigned,
                COUNT(*) FILTER (WHERE assigned_to_id = :actor) AS mine,
                COUNT(*) FILTER (WHERE submitted_at <= :cutoff) AS overdue,
                COUNT(processed_at) AS answered,
                SUM(EXTRACT(EPOCH FROM (processed_at - submitted_at))) AS elapsed
            FROM requests
            GROUP BY queue, profile, status
            SQL, ['actor' => $actorId ?? 0, 'cutoff' => $this->overdueCutoff($hours)], ['cutoff' => Types::DATETIME_IMMUTABLE]);

        $empty = array_fill_keys(array_keys(self::VIEWS), 0);
        $queues = [
            'internal' => ['counts' => $empty, 'stages' => array_fill_keys(array_keys(self::STAGES), 0), 'profiles' => []],
            'external' => ['counts' => $empty, 'stages' => array_fill_keys(array_keys(self::STAGES), 0), 'profiles' => []],
        ];
        $answered = 0;
        $elapsed = 0.0;
        foreach ($rows as $row) {
            $queue = $row['queue'];
            $volume = (int) $row['volume'];
            $status = $row['status'];
            $completed = in_array($status, self::COMPLETED, true);
            $stage = match ($status) {
                'submitted', 'acknowledged' => 'received',
                'on_hold' => 'waiting',
                'processed', 'rejected', 'archived' => 'completed',
                default => 'processing',
            };
            $profile = $this->profiles($queue === 'internal')[$row['profile'] ?? ''] ?? 'Non renseigné';
            $queues[$queue]['profiles'][$profile] = ($queues[$queue]['profiles'][$profile] ?? 0) + $volume;
            $queues[$queue]['stages'][$stage] += $volume;
            $queues[$queue]['counts']['all'] += $volume;
            if ($completed) {
                $queues[$queue]['counts']['completed'] += $volume;
            } else {
                $queues[$queue]['counts']['active'] += $volume;
                foreach (['unassigned', 'mine', 'overdue'] as $view) {
                    $queues[$queue]['counts'][$view] += (int) $row[$view];
                }
            }
            $answered += (int) $row['answered'];
            $elapsed += (float) $row['elapsed'];
        }

        foreach ($queues as &$queue) {
            arsort($queue['profiles']);
        }
        unset($queue);

        $totals = [];
        foreach (array_keys($empty) as $view) {
            $totals[$view] = $queues['internal']['counts'][$view] + $queues['external']['counts'][$view];
        }

        return [
            'queues' => $queues,
            'totals' => $totals,
            'delayHours' => $hours,
            'averageHours' => $answered > 0 ? $elapsed / $answered / 3600 : null,
            'stages' => self::STAGES,
        ];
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
