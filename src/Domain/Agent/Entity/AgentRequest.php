<?php

declare(strict_types=1);

namespace App\Domain\Agent\Entity;

use App\Domain\Access\Entity\User;
use App\Domain\Common\Entity\Traits\IdentifierTrait;
use App\Domain\Common\Entity\Traits\MetadataTrait;
use App\Domain\Common\Entity\Traits\TimestampableTrait;
use App\Domain\Request\Entity\RequestResponseFile;
use App\Domain\Request\Entity\RequestStatusHistory;
use App\Infrastructure\Repository\AgentRequestRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: AgentRequestRepository::class)]
#[ORM\Table(name: 'agent_request')]
#[ORM\UniqueConstraint(name: 'uniq_agent_request_number', columns: ['request_number'])]
#[ORM\Index(name: 'idx_agent_request_status', columns: ['status'])]
#[ORM\HasLifecycleCallbacks]
class AgentRequest
{
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_ON_HOLD = 'on_hold';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_ARCHIVED = 'archived';

    public const STATUS_LABELS = [
        self::STATUS_SUBMITTED => 'Reçue',
        self::STATUS_PROCESSING => 'En cours',
        self::STATUS_ON_HOLD => 'Précisions demandées',
        self::STATUS_PROCESSED => 'Réponse disponible',
        self::STATUS_REJECTED => 'Refusée',
        self::STATUS_ARCHIVED => 'Clôturée',
    ];

    use IdentifierTrait;
    use TimestampableTrait;
    use MetadataTrait;

    #[ORM\ManyToOne(targetEntity: AgentRequestType::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?AgentRequestType $requestType = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?User $requester = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $assignedTo = null;

    #[ORM\Column(type: Types::STRING, length: 40, name: 'request_number')]
    private string $requestNumber = '';

    #[ORM\Column(type: Types::STRING, length: 180)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $description = '';

    #[ORM\Column(type: Types::STRING, length: 32, options: ['default' => 'submitted'])]
    private string $status = self::STATUS_SUBMITTED;

    #[ORM\Column(options: ['default' => false])]
    private bool $opened = false;

    private ?string $persistedStatus = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $submittedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $responseMessage = null;

    #[ORM\Column(type: Types::STRING, length: 2048, nullable: true)]
    private ?string $responseMapUrl = null;

    #[ORM\Column(type: Types::STRING, length: 2048, nullable: true)]
    private ?string $responseDataUrl = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $responseAdditionalInformation = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $internalComment = null;

    /** @var list<UploadedFile> */
    private array $responseUploads = [];

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $payload = null;

    /** @var Collection<int, AgentRequestAttachment> */
    #[ORM\OneToMany(mappedBy: 'agentRequest', targetEntity: AgentRequestAttachment::class, cascade: ['persist', 'remove'])]
    private Collection $attachments;

    /** @var Collection<int, RequestResponseFile> */
    #[ORM\OneToMany(mappedBy: 'agentRequest', targetEntity: RequestResponseFile::class, cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $responseFiles;

    /** @var Collection<int, RequestStatusHistory> */
    #[ORM\OneToMany(mappedBy: 'agentRequest', targetEntity: RequestStatusHistory::class, cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['changedAt' => 'DESC'])]
    private Collection $statusHistory;

    public function __construct()
    {
        $this->submittedAt = new \DateTimeImmutable();
        $this->attachments = new ArrayCollection();
        $this->responseFiles = new ArrayCollection();
        $this->statusHistory = new ArrayCollection();
    }

    public function getRequestType(): ?AgentRequestType
    {
        return $this->requestType;
    }

    public function setRequestType(?AgentRequestType $requestType): static
    {
        $this->requestType = $requestType;

        return $this;
    }

    public function getRequester(): ?User
    {
        return $this->requester;
    }

    public function setRequester(?User $requester): static
    {
        $this->requester = $requester;

        return $this;
    }

    public function getAssignedTo(): ?User
    {
        return $this->assignedTo;
    }

    public function setAssignedTo(?User $assignedTo): static
    {
        $this->assignedTo = $assignedTo;

        return $this;
    }

    public function getRequestNumber(): string
    {
        return $this->requestNumber;
    }

    public function setRequestNumber(string $requestNumber): static
    {
        $this->requestNumber = $requestNumber;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getSubmittedAt(): \DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function setSubmittedAt(\DateTimeImmutable $submittedAt): static
    {
        $this->submittedAt = $submittedAt;

        return $this;
    }

    public function getProcessedAt(): ?\DateTimeImmutable
    {
        return $this->processedAt;
    }

    public function setProcessedAt(?\DateTimeImmutable $processedAt): static
    {
        $this->processedAt = $processedAt;

        return $this;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function setClosedAt(?\DateTimeImmutable $closedAt): static
    {
        $this->closedAt = $closedAt;

        return $this;
    }

    public function getResponseMessage(): ?string { return $this->responseMessage; }
    public function setResponseMessage(?string $value): static { $this->responseMessage = $this->cleanText($value); return $this; }
    public function getResponseMapUrl(): ?string { return $this->responseMapUrl; }
    public function setResponseMapUrl(?string $value): static { $this->responseMapUrl = $this->cleanText($value); return $this; }
    public function getResponseDataUrl(): ?string { return $this->responseDataUrl; }
    public function setResponseDataUrl(?string $value): static { $this->responseDataUrl = $this->cleanText($value); return $this; }
    public function getResponseAdditionalInformation(): ?string { return $this->responseAdditionalInformation; }
    public function setResponseAdditionalInformation(?string $value): static { $this->responseAdditionalInformation = $this->cleanText($value); return $this; }
    public function getInternalComment(): ?string { return $this->internalComment; }
    public function setInternalComment(?string $value): static { $this->internalComment = $this->cleanText($value); return $this; }
    /** @return list<UploadedFile> */
    public function getResponseUploads(): array
    {
        return $this->responseUploads;
    }

    /** @param list<UploadedFile> $uploads */
    public function setResponseUploads(array $uploads): void
    {
        $this->responseUploads = $uploads;
    }

    /** @return array<string, mixed>|null */
    public function getPayload(): ?array
    {
        return $this->payload;
    }

    /** @param array<string, mixed>|null $payload */
    public function setPayload(?array $payload): static
    {
        $this->payload = $payload;

        return $this;
    }

    /** @return Collection<int, AgentRequestAttachment> */
    public function getAttachments(): Collection
    {
        return $this->attachments;
    }

    public function addAttachment(AgentRequestAttachment $attachment): static
    {
        if (!$this->attachments->contains($attachment)) {
            $this->attachments->add($attachment);
            $attachment->setAgentRequest($this);
        }

        return $this;
    }

    /** @return Collection<int, RequestResponseFile> */
    public function getResponseFiles(): Collection { return $this->responseFiles; }

    public function addResponseFile(RequestResponseFile $file): static
    {
        if (!$this->responseFiles->contains($file)) {
            $this->responseFiles->add($file);
            $file->setAgentRequest($this);
        }

        return $this;
    }

    /** @return Collection<int, RequestStatusHistory> */
    public function getStatusHistory(): Collection { return $this->statusHistory; }

    public function addStatusHistory(RequestStatusHistory $history): static
    {
        if (!$this->statusHistory->contains($history)) {
            $this->statusHistory->add($history);
            $history->setAgentRequest($this);
        }

        return $this;
    }

    public function hasResponseContent(): bool
    {
        return $this->responseMessage !== null
            || $this->responseMapUrl !== null
            || $this->responseDataUrl !== null
            || $this->responseAdditionalInformation !== null
            || !$this->responseFiles->isEmpty()
            || $this->responseUploads !== [];
    }

    #[Assert\Callback]
    public function validateWorkflow(ExecutionContextInterface $context): void
    {
        if (
            \in_array($this->status, [self::STATUS_PROCESSED, self::STATUS_REJECTED], true)
            && ($this->persistedStatus === null || $this->persistedStatus !== $this->status)
            && !$this->hasResponseContent()
        ) {
            $context->buildViolation('Ajoutez un message, un lien ou un fichier de restitution avant de publier la réponse.')
                ->atPath('responseMessage')
                ->addViolation();
        }
    }

    #[ORM\PostLoad]
    public function rememberPersistedStatus(): void
    {
        $this->persistedStatus = $this->status;
    }

    public function getStatusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isOpened(): bool
    {
        return $this->opened;
    }

    public function getUrgencyLabel(): string
    {
        return match ($this->getPayloadString('urgencyLevel', 'normal')) {
            'urgent' => 'Urgent',
            'very_urgent' => 'Très urgent',
            default => 'Normal',
        };
    }

    public function getRequestKindLabel(): string
    {
        $requestKinds = $this->getPayloadList('requestKinds');

        return match (true) {
            \in_array('map', $requestKinds, true) && \in_array('data', $requestKinds, true) => 'Carte + données',
            \in_array('map', $requestKinds, true) => 'Carte',
            \in_array('data', $requestKinds, true) => 'Données',
            default => 'Non précisé',
        };
    }

    public function getNetworkTypesLabel(): string
    {
        $networkTypes = $this->getPayloadList('networkTypes');

        return $networkTypes !== [] ? implode(', ', $networkTypes) : 'Non précisé';
    }

    public function getGeographicAreaLabel(): string
    {
        return $this->getPayloadString('geographicArea', 'Non précisée');
    }

    public function getDirectionServiceLabel(): string
    {
        return $this->getPayloadString('directionService', 'Non précisé');
    }

    public function getCenterLabel(): string
    {
        return $this->getPayloadString('center', 'Non précisé');
    }

    public function getDeliveryDestinationLabel(): string
    {
        return $this->getPayloadString('deliveryDestination', 'internal') === 'external'
            ? 'Diffusion externe'
            : 'Usage interne';
    }

    public function getProjectionSystemLabel(): string
    {
        return $this->getPayloadString('projectionSystem', 'Non précisé');
    }

    public function getDataFormatsLabel(): string
    {
        $dataFormats = $this->getPayloadList('dataFormats');

        return $dataFormats !== [] ? implode(', ', $dataFormats) : 'Non précisé';
    }

    public function getMapFormatsLabel(): string
    {
        $mapFormats = $this->getPayloadList('mapFormats');

        return $mapFormats !== [] ? implode(', ', $mapFormats) : 'Non précisé';
    }

    public function getMapScaleLabel(): string
    {
        return $this->getPayloadString('mapScale', 'Non précisée');
    }

    public function getAttachmentDescriptionLabel(): string
    {
        return $this->getPayloadString('attachmentDescription', 'Non précisée');
    }

    public function getOrderReferenceLabel(): string
    {
        return $this->getPayloadString('orderReference', 'Non renseignée');
    }

    public function getRouteDetailsLabel(): string
    {
        return $this->getPayloadString('routeDetails', 'Non précisé');
    }

    public function getHasProvidedDataLabel(): string
    {
        return $this->getPayloadBool('hasProvidedData') ? 'Oui' : 'Non';
    }

    public function getUrgencyJustificationLabel(): string
    {
        return $this->getPayloadString('urgencyJustification', 'Non renseignée');
    }

    /**
     * @return list<string>
     */
    private function getPayloadList(string $key): array
    {
        $value = $this->payload[$key] ?? null;
        if (!\is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $item): string => trim((string) $item),
            $value,
        ), static fn (string $item): bool => $item !== ''));
    }

    private function getPayloadString(string $key, string $default = ''): string
    {
        $value = trim((string) ($this->payload[$key] ?? ''));

        return $value !== '' ? $value : $default;
    }

    private function getPayloadBool(string $key): bool
    {
        return (bool) ($this->payload[$key] ?? false);
    }

    private function cleanText(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value !== '' ? $value : null;
    }

    public function __toString(): string
    {
        return $this->requestNumber;
    }
}
