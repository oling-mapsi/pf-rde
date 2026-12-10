<?php

declare(strict_types=1);

namespace App\Domain\Request\Entity;

use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Access\Entity\User;
use App\Domain\Agent\Entity\AgentRequest;
use App\Domain\Common\Entity\Traits\IdentifierTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'request_status_history')]
#[ORM\Index(name: 'idx_status_history_agent', columns: ['agent_request_id', 'changed_at'])]
#[ORM\Index(name: 'idx_status_history_external', columns: ['external_request_id', 'changed_at'])]
#[ORM\HasLifecycleCallbacks]
class RequestStatusHistory
{
    use IdentifierTrait;

    #[ORM\ManyToOne(targetEntity: AgentRequest::class, inversedBy: 'statusHistory')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?AgentRequest $agentRequest = null;

    #[ORM\ManyToOne(targetEntity: ExternalResourceRequest::class, inversedBy: 'statusHistory')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?ExternalResourceRequest $externalRequest = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'changed_by_id', nullable: true, onDelete: 'SET NULL')]
    private ?User $changedBy = null;

    #[ORM\Column(type: Types::STRING, length: 32, nullable: true)]
    private ?string $fromStatus = null;

    #[ORM\Column(type: Types::STRING, length: 32)]
    private string $toStatus = '';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $changedAt;

    public function __construct()
    {
        $this->changedAt = new \DateTimeImmutable();
    }

    public function getAgentRequest(): ?AgentRequest { return $this->agentRequest; }
    public function setAgentRequest(?AgentRequest $value): static { $this->agentRequest = $value; if ($value !== null) { $this->externalRequest = null; } return $this; }
    public function getExternalRequest(): ?ExternalResourceRequest { return $this->externalRequest; }
    public function setExternalRequest(?ExternalResourceRequest $value): static { $this->externalRequest = $value; if ($value !== null) { $this->agentRequest = null; } return $this; }
    public function getChangedBy(): ?User { return $this->changedBy; }
    public function setChangedBy(?User $value): static { $this->changedBy = $value; return $this; }
    public function getFromStatus(): ?string { return $this->fromStatus; }
    public function setFromStatus(?string $value): static { $this->fromStatus = $value; return $this; }
    public function getToStatus(): string { return $this->toStatus; }
    public function setToStatus(string $value): static { $this->toStatus = $value; return $this; }
    public function getChangedAt(): \DateTimeImmutable { return $this->changedAt; }

    public function getFromStatusLabel(): string
    {
        return $this->label($this->fromStatus);
    }

    public function getToStatusLabel(): string
    {
        return $this->label($this->toStatus);
    }

    private function label(?string $status): string
    {
        if ($status === null || $status === '') {
            return 'Création';
        }

        return AgentRequest::STATUS_LABELS[$status]
            ?? ExternalResourceRequest::STATUS_LABELS[$status]
            ?? $status;
    }
}
