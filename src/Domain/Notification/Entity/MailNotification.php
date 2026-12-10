<?php

declare(strict_types=1);

namespace App\Domain\Notification\Entity;

use App\Domain\Common\Entity\Traits\IdentifierTrait;
use App\Domain\Common\Entity\Traits\TimestampableTrait;
use App\Infrastructure\Repository\MailNotificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MailNotificationRepository::class)]
#[ORM\Table(name: 'mail_notification')]
#[ORM\Index(name: 'idx_mail_notification_status', columns: ['status', 'created_at'])]
#[ORM\Index(name: 'idx_mail_notification_event', columns: ['event_type'])]
#[ORM\HasLifecycleCallbacks]
class MailNotification
{
    use IdentifierTrait;
    use TimestampableTrait;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_FAILED = 'failed';
    public const STATUS_UNCERTAIN = 'uncertain';

    #[ORM\Column(type: Types::STRING, length: 64, unique: true)]
    private string $idempotencyKey;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $eventType;

    #[ORM\Column(type: Types::STRING, length: 80, nullable: true)]
    private ?string $resourceType = null;

    #[ORM\Column(type: Types::STRING, length: 80, nullable: true)]
    private ?string $resourceId = null;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $businessReference = null;

    #[ORM\Column(type: Types::STRING, length: 180)]
    private string $recipientEmail;

    #[ORM\Column(type: Types::STRING, length: 180, nullable: true)]
    private ?string $recipientName = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $subject;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column(options: ['default' => 0])]
    private int $attempts = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastAttemptAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $acceptedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lastError = null;

    public function __construct(string $idempotencyKey, string $eventType, string $recipientEmail, string $subject)
    {
        $this->idempotencyKey = $idempotencyKey;
        $this->eventType = $eventType;
        $this->recipientEmail = strtolower(trim($recipientEmail));
        $this->subject = trim($subject);
    }

    public function getIdempotencyKey(): string { return $this->idempotencyKey; }
    public function getEventType(): string { return $this->eventType; }
    public function getResourceType(): ?string { return $this->resourceType; }
    public function setResourceType(?string $value): static { $this->resourceType = $value; return $this; }
    public function getResourceId(): ?string { return $this->resourceId; }
    public function setResourceId(?string $value): static { $this->resourceId = $value; return $this; }
    public function getBusinessReference(): ?string { return $this->businessReference; }
    public function setBusinessReference(?string $value): static { $this->businessReference = $value; return $this; }
    public function getRecipientEmail(): string { return $this->recipientEmail; }
    public function getRecipientName(): ?string { return $this->recipientName; }
    public function setRecipientName(?string $value): static { $this->recipientName = $value; return $this; }
    public function getSubject(): string { return $this->subject; }
    public function getStatus(): string { return $this->status; }
    public function getAttempts(): int { return $this->attempts; }
    public function getLastAttemptAt(): ?\DateTimeImmutable { return $this->lastAttemptAt; }
    public function getAcceptedAt(): ?\DateTimeImmutable { return $this->acceptedAt; }
    public function getLastError(): ?string { return $this->lastError; }
    public function markProcessing(): void { $this->status = self::STATUS_PROCESSING; ++$this->attempts; $this->lastAttemptAt = new \DateTimeImmutable(); $this->lastError = null; }
    public function markAccepted(): void { $this->status = self::STATUS_ACCEPTED; $this->acceptedAt = new \DateTimeImmutable(); $this->lastError = null; }
    public function markFailed(string $error): void { $this->status = self::STATUS_FAILED; $this->lastError = $error; }
    public function markUncertain(string $error): void { $this->status = self::STATUS_UNCERTAIN; $this->lastError = $error; }
    public function retry(): void { $this->status = self::STATUS_PENDING; $this->lastError = null; }
}
