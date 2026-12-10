<?php

declare(strict_types=1);

namespace App\Domain\Security\Entity;

use App\Domain\Common\Entity\Traits\IdentifierTrait;
use App\Domain\Common\Entity\Traits\TimestampableTrait;
use App\Infrastructure\Repository\SecuritySettingsRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SecuritySettingsRepository::class)]
#[ORM\Table(name: 'security_settings')]
#[ORM\HasLifecycleCallbacks]
class SecuritySettings
{
    use IdentifierTrait;
    use TimestampableTrait;

    #[ORM\Column(options: ['default' => true])]
    private bool $captchaEnabled = true;

    #[ORM\Column(options: ['default' => true])]
    private bool $rateLimitEnabled = true;

    #[ORM\Column(options: ['default' => 900])]
    private int $captchaTtlSeconds = 900;

    #[ORM\Column(options: ['default' => 15])]
    private int $rateLimitWindowMinutes = 15;

    #[ORM\Column(options: ['default' => 5])]
    private int $contactLimit = 5;

    #[ORM\Column(options: ['default' => 5])]
    private int $publicRequestLimit = 5;

    #[ORM\Column(options: ['default' => 20])]
    private int $authenticatedRequestLimit = 20;

    #[ORM\Column(options: ['default' => 3])]
    private int $registrationLimit = 3;

    #[ORM\Column(options: ['default' => 3])]
    private int $accountActionLimit = 3;

    #[ORM\Column(options: ['default' => 5])]
    private int $loginLimit = 5;

    #[ORM\Column(options: ['default' => 24])]
    private int $activationTtlHours = 24;

    #[ORM\Column(options: ['default' => 60])]
    private int $passwordResetTtlMinutes = 60;

    #[ORM\Column(options: ['default' => 168])]
    private int $publicDeliveryTtlHours = 168;

    public function isCaptchaEnabled(): bool { return $this->captchaEnabled; }
    public function setCaptchaEnabled(bool $value): static { $this->captchaEnabled = $value; return $this; }
    public function isRateLimitEnabled(): bool { return $this->rateLimitEnabled; }
    public function setRateLimitEnabled(bool $value): static { $this->rateLimitEnabled = $value; return $this; }
    public function getCaptchaTtlSeconds(): int { return $this->captchaTtlSeconds; }
    public function setCaptchaTtlSeconds(int $value): static { $this->captchaTtlSeconds = $value; return $this; }
    public function getRateLimitWindowMinutes(): int { return $this->rateLimitWindowMinutes; }
    public function setRateLimitWindowMinutes(int $value): static { $this->rateLimitWindowMinutes = $value; return $this; }
    public function getContactLimit(): int { return $this->contactLimit; }
    public function setContactLimit(int $value): static { $this->contactLimit = $value; return $this; }
    public function getPublicRequestLimit(): int { return $this->publicRequestLimit; }
    public function setPublicRequestLimit(int $value): static { $this->publicRequestLimit = $value; return $this; }
    public function getAuthenticatedRequestLimit(): int { return $this->authenticatedRequestLimit; }
    public function setAuthenticatedRequestLimit(int $value): static { $this->authenticatedRequestLimit = $value; return $this; }
    public function getRegistrationLimit(): int { return $this->registrationLimit; }
    public function setRegistrationLimit(int $value): static { $this->registrationLimit = $value; return $this; }
    public function getAccountActionLimit(): int { return $this->accountActionLimit; }
    public function setAccountActionLimit(int $value): static { $this->accountActionLimit = $value; return $this; }
    public function getLoginLimit(): int { return $this->loginLimit; }
    public function setLoginLimit(int $value): static { $this->loginLimit = $value; return $this; }
    public function getActivationTtlHours(): int { return $this->activationTtlHours; }
    public function setActivationTtlHours(int $value): static { $this->activationTtlHours = $value; return $this; }
    public function getPasswordResetTtlMinutes(): int { return $this->passwordResetTtlMinutes; }
    public function setPasswordResetTtlMinutes(int $value): static { $this->passwordResetTtlMinutes = $value; return $this; }
    public function getPublicDeliveryTtlHours(): int { return $this->publicDeliveryTtlHours; }
    public function setPublicDeliveryTtlHours(int $value): static { $this->publicDeliveryTtlHours = $value; return $this; }
}
