<?php

declare(strict_types=1);

namespace App\Domain\Notification\Entity;

use App\Domain\Common\Entity\Traits\IdentifierTrait;
use App\Domain\Common\Entity\Traits\TimestampableTrait;
use App\Infrastructure\Repository\MailSettingsRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MailSettingsRepository::class)]
#[ORM\Table(name: 'mail_settings')]
#[ORM\HasLifecycleCallbacks]
class MailSettings
{
    use IdentifierTrait;
    use TimestampableTrait;

    public const DEFAULT_REQUEST_RESPONSE_DELAY_HOURS = 72;

    #[ORM\Column(options: ['default' => true])]
    private bool $enabled = true;

    /** @var array<string, string|int>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $transportOptions = null;

    #[ORM\Column(type: Types::STRING, length: 180, nullable: true)]
    private ?string $fromEmail = null;

    #[ORM\Column(type: Types::STRING, length: 180, nullable: true)]
    private ?string $fromName = 'Routes de Guadeloupe';

    #[ORM\Column(type: Types::STRING, length: 180, nullable: true)]
    private ?string $replyToEmail = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $sigRecipients = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $publicRequestRecipients = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $agentRequestRecipients = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $partnerRequestRecipients = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $contactRecipients = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $adminRecipients = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $contactAcknowledgementEnabled = true;

    #[ORM\Column(options: ['default' => true])]
    private bool $requestAcknowledgementsEnabled = true;

    #[ORM\Column(options: ['default' => self::DEFAULT_REQUEST_RESPONSE_DELAY_HOURS])]
    private int $requestResponseDelayHours = self::DEFAULT_REQUEST_RESPONSE_DELAY_HOURS;

    #[ORM\Column(options: ['default' => false])]
    private bool $requestResponseDelayVisible = false;

    #[ORM\Column(options: ['default' => true])]
    private bool $serviceNotificationsEnabled = true;

    #[ORM\Column(options: ['default' => true])]
    private bool $statusNotificationsEnabled = true;

    #[ORM\Column(options: ['default' => false])]
    private bool $registrationAdminNotificationEnabled = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastConnectionTestAt = null;

    #[ORM\Column(type: Types::STRING, length: 16, nullable: true)]
    private ?string $lastConnectionTestStatus = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lastConnectionTestError = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastEmailTestAt = null;

    #[ORM\Column(type: Types::STRING, length: 16, nullable: true)]
    private ?string $lastEmailTestStatus = null;

    public function isEnabled(): bool { return $this->enabled; }
    public function setEnabled(bool $enabled): static { $this->enabled = $enabled; return $this; }

    /** @return array<string, string|int>|null */
    public function getTransportOptions(): ?array
    {
        return $this->transportOptions;
    }

    /** @param array<string, string|int>|null $options */
    public function setTransportOptions(?array $options): void
    {
        $this->transportOptions = $options;
    }
    public function getFromEmail(): ?string { return $this->fromEmail; }
    public function setFromEmail(?string $value): static { $this->fromEmail = $this->clean($value); return $this; }
    public function getFromName(): ?string { return $this->fromName; }
    public function setFromName(?string $value): static { $this->fromName = $this->clean($value); return $this; }
    public function getReplyToEmail(): ?string { return $this->replyToEmail; }
    public function setReplyToEmail(?string $value): static { $this->replyToEmail = $this->clean($value); return $this; }
    public function getSigRecipients(): ?string { return $this->sigRecipients; }
    public function setSigRecipients(?string $value): static { $this->sigRecipients = $this->clean($value); return $this; }
    public function getPublicRequestRecipients(): ?string { return $this->publicRequestRecipients; }
    public function setPublicRequestRecipients(?string $value): static { $this->publicRequestRecipients = $this->clean($value); return $this; }
    public function getAgentRequestRecipients(): ?string { return $this->agentRequestRecipients; }
    public function setAgentRequestRecipients(?string $value): static { $this->agentRequestRecipients = $this->clean($value); return $this; }
    public function getPartnerRequestRecipients(): ?string { return $this->partnerRequestRecipients; }
    public function setPartnerRequestRecipients(?string $value): static { $this->partnerRequestRecipients = $this->clean($value); return $this; }
    public function getContactRecipients(): ?string { return $this->contactRecipients; }
    public function setContactRecipients(?string $value): static { $this->contactRecipients = $this->clean($value); return $this; }
    public function getAdminRecipients(): ?string { return $this->adminRecipients; }
    public function setAdminRecipients(?string $value): static { $this->adminRecipients = $this->clean($value); return $this; }
    public function isContactAcknowledgementEnabled(): bool { return $this->contactAcknowledgementEnabled; }
    public function setContactAcknowledgementEnabled(bool $value): static { $this->contactAcknowledgementEnabled = $value; return $this; }
    public function isRequestAcknowledgementsEnabled(): bool { return $this->requestAcknowledgementsEnabled; }
    public function setRequestAcknowledgementsEnabled(bool $value): static { $this->requestAcknowledgementsEnabled = $value; return $this; }

    public function getRequestResponseDelayHours(): int
    {
        return $this->requestResponseDelayHours;
    }

    public function setRequestResponseDelayHours(int $hours): void
    {
        $this->requestResponseDelayHours = $hours;
    }

    public function isRequestResponseDelayVisible(): bool
    {
        return $this->requestResponseDelayVisible;
    }

    public function setRequestResponseDelayVisible(bool $visible): void
    {
        $this->requestResponseDelayVisible = $visible;
    }

    public function isServiceNotificationsEnabled(): bool { return $this->serviceNotificationsEnabled; }
    public function setServiceNotificationsEnabled(bool $value): static { $this->serviceNotificationsEnabled = $value; return $this; }
    public function isStatusNotificationsEnabled(): bool { return $this->statusNotificationsEnabled; }
    public function setStatusNotificationsEnabled(bool $value): static { $this->statusNotificationsEnabled = $value; return $this; }
    public function isRegistrationAdminNotificationEnabled(): bool { return $this->registrationAdminNotificationEnabled; }
    public function setRegistrationAdminNotificationEnabled(bool $value): static { $this->registrationAdminNotificationEnabled = $value; return $this; }
    public function getLastConnectionTestAt(): ?\DateTimeImmutable { return $this->lastConnectionTestAt; }
    public function getLastConnectionTestStatus(): ?string { return $this->lastConnectionTestStatus; }
    public function getLastConnectionTestError(): ?string { return $this->lastConnectionTestError; }
    public function recordConnectionTest(bool $success, ?string $error = null): void { $this->lastConnectionTestAt = new \DateTimeImmutable(); $this->lastConnectionTestStatus = $success ? 'success' : 'failed'; $this->lastConnectionTestError = $error; }
    public function getLastEmailTestAt(): ?\DateTimeImmutable { return $this->lastEmailTestAt; }
    public function getLastEmailTestStatus(): ?string { return $this->lastEmailTestStatus; }
    public function recordEmailTest(string $status): void { $this->lastEmailTestAt = new \DateTimeImmutable(); $this->lastEmailTestStatus = $status; }

    private function clean(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;
        return $value !== '' ? $value : null;
    }
}
