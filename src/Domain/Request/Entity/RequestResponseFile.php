<?php

declare(strict_types=1);

namespace App\Domain\Request\Entity;

use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Access\Entity\User;
use App\Domain\Agent\Entity\AgentRequest;
use App\Domain\Common\Entity\Traits\IdentifierTrait;
use App\Domain\Common\Entity\Traits\TimestampableTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'request_response_file')]
#[ORM\Index(name: 'idx_response_file_agent', columns: ['agent_request_id'])]
#[ORM\Index(name: 'idx_response_file_external', columns: ['external_request_id'])]
#[ORM\HasLifecycleCallbacks]
class RequestResponseFile
{
    use IdentifierTrait;
    use TimestampableTrait;

    #[ORM\ManyToOne(targetEntity: AgentRequest::class, inversedBy: 'responseFiles')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?AgentRequest $agentRequest = null;

    #[ORM\ManyToOne(targetEntity: ExternalResourceRequest::class, inversedBy: 'responseFiles')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?ExternalResourceRequest $externalRequest = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $uploadedBy = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $originalName = '';

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $storagePath = '';

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $mimeType = '';

    #[ORM\Column(type: Types::BIGINT)]
    private int $sizeBytes = 0;

    public function getAgentRequest(): ?AgentRequest { return $this->agentRequest; }
    public function setAgentRequest(?AgentRequest $value): static { $this->agentRequest = $value; if ($value !== null) { $this->externalRequest = null; } return $this; }
    public function getExternalRequest(): ?ExternalResourceRequest { return $this->externalRequest; }
    public function setExternalRequest(?ExternalResourceRequest $value): static { $this->externalRequest = $value; if ($value !== null) { $this->agentRequest = null; } return $this; }
    public function getUploadedBy(): ?User { return $this->uploadedBy; }
    public function setUploadedBy(?User $value): static { $this->uploadedBy = $value; return $this; }
    public function getOriginalName(): string { return $this->originalName; }
    public function setOriginalName(string $value): static { $this->originalName = $value; return $this; }
    public function getStoragePath(): string { return $this->storagePath; }
    public function setStoragePath(string $value): static { $this->storagePath = $value; return $this; }
    public function getMimeType(): string { return $this->mimeType; }
    public function setMimeType(string $value): static { $this->mimeType = $value; return $this; }
    public function getSizeBytes(): int { return $this->sizeBytes; }
    public function setSizeBytes(int $value): static { $this->sizeBytes = $value; return $this; }

    public function __toString(): string
    {
        return $this->originalName;
    }
}
