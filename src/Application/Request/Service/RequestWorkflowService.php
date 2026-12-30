<?php

declare(strict_types=1);

namespace App\Application\Request\Service;

use App\Application\Notification\MailNotificationService;
use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Access\Entity\User;
use App\Domain\Agent\Entity\AgentRequest;
use App\Domain\Notification\Entity\MailNotification;
use App\Domain\Request\Entity\RequestResponseFile;
use App\Domain\Request\Entity\RequestStatusHistory;
use App\Infrastructure\Logging\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

final class RequestWorkflowService
{
    /** @var array<string, list<string>> */
    private const AGENT_TRANSITIONS = [
        AgentRequest::STATUS_SUBMITTED => [AgentRequest::STATUS_PROCESSING, AgentRequest::STATUS_ON_HOLD, AgentRequest::STATUS_PROCESSED, AgentRequest::STATUS_REJECTED],
        AgentRequest::STATUS_PROCESSING => [AgentRequest::STATUS_ON_HOLD, AgentRequest::STATUS_PROCESSED, AgentRequest::STATUS_REJECTED],
        AgentRequest::STATUS_ON_HOLD => [AgentRequest::STATUS_PROCESSING, AgentRequest::STATUS_PROCESSED, AgentRequest::STATUS_REJECTED],
        AgentRequest::STATUS_PROCESSED => [AgentRequest::STATUS_ARCHIVED],
        AgentRequest::STATUS_REJECTED => [AgentRequest::STATUS_ARCHIVED],
        AgentRequest::STATUS_ARCHIVED => [],
    ];

    /** @var array<string, list<string>> */
    private const EXTERNAL_TRANSITIONS = [
        ExternalResourceRequest::STATUS_SUBMITTED => [ExternalResourceRequest::STATUS_ACKNOWLEDGED, ExternalResourceRequest::STATUS_IN_REVIEW, ExternalResourceRequest::STATUS_PROCESSING, ExternalResourceRequest::STATUS_ON_HOLD, ExternalResourceRequest::STATUS_PROCESSED, ExternalResourceRequest::STATUS_REJECTED],
        ExternalResourceRequest::STATUS_ACKNOWLEDGED => [ExternalResourceRequest::STATUS_IN_REVIEW, ExternalResourceRequest::STATUS_PROCESSING, ExternalResourceRequest::STATUS_ON_HOLD, ExternalResourceRequest::STATUS_PROCESSED, ExternalResourceRequest::STATUS_REJECTED],
        ExternalResourceRequest::STATUS_IN_REVIEW => [ExternalResourceRequest::STATUS_PROCESSING, ExternalResourceRequest::STATUS_ON_HOLD, ExternalResourceRequest::STATUS_PROCESSED, ExternalResourceRequest::STATUS_REJECTED],
        ExternalResourceRequest::STATUS_PROCESSING => [ExternalResourceRequest::STATUS_ON_HOLD, ExternalResourceRequest::STATUS_PROCESSED, ExternalResourceRequest::STATUS_REJECTED],
        ExternalResourceRequest::STATUS_ON_HOLD => [ExternalResourceRequest::STATUS_IN_REVIEW, ExternalResourceRequest::STATUS_PROCESSING, ExternalResourceRequest::STATUS_PROCESSED, ExternalResourceRequest::STATUS_REJECTED],
        ExternalResourceRequest::STATUS_PROCESSED => [ExternalResourceRequest::STATUS_ARCHIVED],
        ExternalResourceRequest::STATUS_REJECTED => [ExternalResourceRequest::STATUS_ARCHIVED],
        ExternalResourceRequest::STATUS_ARCHIVED => [],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
        private readonly MailNotificationService $notifications,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /** @return array<string, string> */
    public function statusChoices(string $entityClass, string $current): array
    {
        $labels = $entityClass === AgentRequest::class ? AgentRequest::STATUS_LABELS : ExternalResourceRequest::STATUS_LABELS;

        return $this->choices($current, $labels, $this->transitions($entityClass));
    }

    /** @return array<string, string> */
    public function quickStatusChoices(string $entityClass, string $current): array
    {
        return array_filter(
            $this->statusChoices($entityClass, $current),
            static fn (string $status): bool => !in_array($status, [$current, AgentRequest::STATUS_PROCESSED, AgentRequest::STATUS_REJECTED], true),
        );
    }

    /** @return list<MailNotification> */
    public function update(
        AgentRequest|ExternalResourceRequest $request,
        string $previousStatus,
        ?User $previousAssignee,
        ?User $actor,
    ): array {
        $isInternal = $request instanceof AgentRequest;
        $resourceType = $isInternal ? 'agent_request' : 'external_resource_request';
        $entityClass = $isInternal ? AgentRequest::class : ExternalResourceRequest::class;
        $status = $request->getStatus();
        $this->assertTransition($previousStatus, $status, $this->transitions($entityClass));
        $files = [];

        try {
            $this->applyDates($request, $previousStatus);
            foreach ($request->getResponseUploads() as $upload) {
                $file = $this->storeResponseFile($upload, $actor);
                $files[] = $file;
                $request->addResponseFile($file);
                $this->entityManager->persist($file);
            }
            $this->recordHistory($request, $previousStatus, $actor);
            $this->audit((string) $request->getRequestNumber(), $resourceType, $previousStatus, $status, $actor);

            $notifications = [];
            if ($previousStatus !== $status) {
                $notifications = $isInternal
                    ? $this->notifications->queueAgentRequestStatusUpdated($request)
                    : $this->notifications->queueExternalRequestStatusUpdated($request);
            }
            if ($isInternal && $request->getAssignedTo() !== null && $request->getAssignedTo() !== $previousAssignee) {
                $notifications = array_merge($notifications, $this->notifications->queueAgentAssignment($request));
            }
            $this->entityManager->flush();
            $request->setResponseUploads([]);

            return $notifications;
        } catch (\Throwable $exception) {
            foreach ($files as $file) {
                (new Filesystem())->remove($this->projectDir.'/var/uploads/'.$file->getStoragePath());
            }

            throw $exception;
        }
    }

    /** @return array<string, list<string>> */
    private function transitions(string $entityClass): array
    {
        return $entityClass === AgentRequest::class ? self::AGENT_TRANSITIONS : self::EXTERNAL_TRANSITIONS;
    }

    private function applyDates(AgentRequest|ExternalResourceRequest $request, string $previousStatus): void
    {
        $status = $request->getStatus();
        if ($status === ExternalResourceRequest::STATUS_ACKNOWLEDGED && $request instanceof ExternalResourceRequest && $request->getAcknowledgedAt() === null) {
            $request->setAcknowledgedAt(new \DateTimeImmutable());
        }
        if (\in_array($status, [AgentRequest::STATUS_PROCESSED, AgentRequest::STATUS_REJECTED], true) && $previousStatus !== $status && $request->getProcessedAt() === null) {
            $request->setProcessedAt(new \DateTimeImmutable());
        }
        if ($status === AgentRequest::STATUS_ARCHIVED && $previousStatus !== $status && $request->getClosedAt() === null) {
            $request->setClosedAt(new \DateTimeImmutable());
        }
    }

    private function storeResponseFile(UploadedFile $upload, ?User $actor): RequestResponseFile
    {
        $extension = strtolower($upload->getClientOriginalExtension());
        if (!\in_array($extension, RequestResponseFilePolicy::EXTENSIONS, true)) {
            throw new \DomainException('Extension de fichier de restitution non autorisée.');
        }

        $relativeDirectory = sprintf('request_responses/%s', date('Y/m'));
        $directory = $this->projectDir.'/var/uploads/'.$relativeDirectory;
        (new Filesystem())->mkdir($directory);
        $filename = Uuid::v7()->toRfc4122().'.'.$extension;
        $originalName = basename(str_replace('\\', '/', $upload->getClientOriginalName()));
        $originalName = preg_replace('/[\x00-\x1F\x7F]+/u', '', $originalName) ?: 'restitution.'.$extension;
        $mimeType = $upload->getMimeType() ?? 'application/octet-stream';
        $size = $upload->getSize() ?? 0;
        $file = (new RequestResponseFile())
            ->setUploadedBy($actor)
            ->setOriginalName(mb_substr($originalName, 0, 255))
            ->setStoragePath($relativeDirectory.'/'.$filename)
            ->setMimeType($mimeType)
            ->setSizeBytes($size);
        $upload->move($directory, $filename);

        return $file;
    }

    private function recordHistory(AgentRequest|ExternalResourceRequest $request, string $previousStatus, ?User $actor): void
    {
        if ($previousStatus === $request->getStatus()) {
            return;
        }
        $history = (new RequestStatusHistory())
            ->setChangedBy($actor)
            ->setFromStatus($previousStatus)
            ->setToStatus($request->getStatus());
        $request->addStatusHistory($history);
        $this->entityManager->persist($history);
    }

    private function audit(string $reference, string $resourceType, string $from, string $to, ?User $actor): void
    {
        if ($from === $to) {
            return;
        }
        $this->auditLogger->log(
            action: $resourceType.'.status_changed',
            resourceType: $resourceType,
            resourceIdentifier: $reference,
            actor: $actor,
            context: ['from' => $from, 'to' => $to],
            sensitive: true,
        );
    }

    /** @param array<string, list<string>> $transitions */
    private function assertTransition(string $from, string $to, array $transitions): void
    {
        if ($from === $to) {
            return;
        }
        if (!\in_array($to, $transitions[$from] ?? [], true)) {
            throw new \DomainException(sprintf('Transition de statut interdite : %s vers %s.', $from, $to));
        }
    }

    /** @param array<string, string> $labels @param array<string, list<string>> $transitions @return array<string, string> */
    private function choices(string $current, array $labels, array $transitions): array
    {
        $statuses = array_values(array_unique(array_merge([$current], $transitions[$current] ?? [])));
        $choices = [];
        foreach ($statuses as $status) {
            $choices[$labels[$status] ?? $status] = $status;
        }

        return $choices;
    }
}
