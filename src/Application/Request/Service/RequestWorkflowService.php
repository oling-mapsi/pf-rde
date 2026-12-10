<?php

declare(strict_types=1);

namespace App\Application\Request\Service;

use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Access\Entity\User;
use App\Domain\Agent\Entity\AgentRequest;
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
        AgentRequest::STATUS_SUBMITTED => [AgentRequest::STATUS_PROCESSING, AgentRequest::STATUS_ON_HOLD, AgentRequest::STATUS_REJECTED],
        AgentRequest::STATUS_PROCESSING => [AgentRequest::STATUS_ON_HOLD, AgentRequest::STATUS_PROCESSED, AgentRequest::STATUS_REJECTED],
        AgentRequest::STATUS_ON_HOLD => [AgentRequest::STATUS_PROCESSING, AgentRequest::STATUS_REJECTED],
        AgentRequest::STATUS_PROCESSED => [AgentRequest::STATUS_ARCHIVED],
        AgentRequest::STATUS_REJECTED => [AgentRequest::STATUS_ARCHIVED],
        AgentRequest::STATUS_ARCHIVED => [],
    ];

    /** @var array<string, list<string>> */
    private const EXTERNAL_TRANSITIONS = [
        ExternalResourceRequest::STATUS_SUBMITTED => [ExternalResourceRequest::STATUS_ACKNOWLEDGED, ExternalResourceRequest::STATUS_IN_REVIEW, ExternalResourceRequest::STATUS_PROCESSING, ExternalResourceRequest::STATUS_ON_HOLD, ExternalResourceRequest::STATUS_REJECTED],
        ExternalResourceRequest::STATUS_ACKNOWLEDGED => [ExternalResourceRequest::STATUS_IN_REVIEW, ExternalResourceRequest::STATUS_PROCESSING, ExternalResourceRequest::STATUS_ON_HOLD, ExternalResourceRequest::STATUS_REJECTED],
        ExternalResourceRequest::STATUS_IN_REVIEW => [ExternalResourceRequest::STATUS_PROCESSING, ExternalResourceRequest::STATUS_ON_HOLD, ExternalResourceRequest::STATUS_REJECTED],
        ExternalResourceRequest::STATUS_PROCESSING => [ExternalResourceRequest::STATUS_ON_HOLD, ExternalResourceRequest::STATUS_PROCESSED, ExternalResourceRequest::STATUS_REJECTED],
        ExternalResourceRequest::STATUS_ON_HOLD => [ExternalResourceRequest::STATUS_IN_REVIEW, ExternalResourceRequest::STATUS_PROCESSING, ExternalResourceRequest::STATUS_REJECTED],
        ExternalResourceRequest::STATUS_PROCESSED => [ExternalResourceRequest::STATUS_ARCHIVED],
        ExternalResourceRequest::STATUS_REJECTED => [ExternalResourceRequest::STATUS_ARCHIVED],
        ExternalResourceRequest::STATUS_ARCHIVED => [],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /** @return array<string, string> */
    public function agentStatusChoices(string $current): array
    {
        return $this->choices($current, AgentRequest::STATUS_LABELS, self::AGENT_TRANSITIONS);
    }

    /** @return array<string, string> */
    public function externalStatusChoices(string $current): array
    {
        return $this->choices($current, ExternalResourceRequest::STATUS_LABELS, self::EXTERNAL_TRANSITIONS);
    }

    public function updateAgent(AgentRequest $request, string $previousStatus, ?User $actor): void
    {
        $this->assertTransition($previousStatus, $request->getStatus(), self::AGENT_TRANSITIONS);
        $this->applyDates($request, $previousStatus);
        $this->storeResponseFile($request, $request->getResponseUpload(), $actor);
        $this->recordHistory($request, $previousStatus, $actor);
        $request->setResponseUpload(null);
        $this->entityManager->persist($request);
        $this->audit($request->getRequestNumber(), 'agent_request', $previousStatus, $request->getStatus(), $actor);
        $this->entityManager->flush();
    }

    public function updateExternal(ExternalResourceRequest $request, string $previousStatus, ?User $actor): void
    {
        $this->assertTransition($previousStatus, $request->getStatus(), self::EXTERNAL_TRANSITIONS);
        $this->applyDates($request, $previousStatus);
        $this->storeResponseFile($request, $request->getResponseUpload(), $actor);
        $this->recordHistory($request, $previousStatus, $actor);
        $request->setResponseUpload(null);
        $this->entityManager->persist($request);
        $this->audit((string) $request->getRequestNumber(), 'external_resource_request', $previousStatus, $request->getStatus(), $actor);
        $this->entityManager->flush();
    }

    /** @param AgentRequest|ExternalResourceRequest $request */
    private function applyDates(object $request, string $previousStatus): void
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

    /** @param AgentRequest|ExternalResourceRequest $request */
    private function storeResponseFile(object $request, ?UploadedFile $upload, ?User $actor): void
    {
        if (!$upload instanceof UploadedFile) {
            return;
        }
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
        $upload->move($directory, $filename);

        $file = (new RequestResponseFile())
            ->setUploadedBy($actor)
            ->setOriginalName(mb_substr($originalName, 0, 255))
            ->setStoragePath($relativeDirectory.'/'.$filename)
            ->setMimeType($mimeType)
            ->setSizeBytes($size);
        $request->addResponseFile($file);
        $this->entityManager->persist($file);
    }

    /** @param AgentRequest|ExternalResourceRequest $request */
    private function recordHistory(object $request, string $previousStatus, ?User $actor): void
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
