<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Domain\Security\Entity\SecuritySettings;
use App\Infrastructure\Repository\SecuritySettingsRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class SecurityConfigurationService
{
    public function __construct(
        private readonly SecuritySettingsRepository $repository,
        #[Autowire('%app.security.captcha_force_enabled%')]
        private readonly bool $captchaForceEnabled,
        #[Autowire('%app.security.rate_limit_force_enabled%')]
        private readonly bool $rateLimitForceEnabled,
        #[Autowire('%app.security.captcha_difficulty%')]
        private readonly int $captchaDifficulty,
    ) {
    }

    public function settings(): SecuritySettings
    {
        return $this->repository->findCurrent() ?? new SecuritySettings();
    }

    public function isCaptchaEnabled(?SecuritySettings $settings = null): bool
    {
        return $this->captchaForceEnabled || ($settings ?? $this->settings())->isCaptchaEnabled();
    }

    public function isRateLimitEnabled(?SecuritySettings $settings = null): bool
    {
        return $this->rateLimitForceEnabled || ($settings ?? $this->settings())->isRateLimitEnabled();
    }

    public function captchaTtlSeconds(?SecuritySettings $settings = null): int
    {
        return ($settings ?? $this->settings())->getCaptchaTtlSeconds();
    }

    public function captchaDifficulty(): int
    {
        return max(12, min(22, $this->captchaDifficulty));
    }

    public function rateLimitWindowSeconds(?SecuritySettings $settings = null): int
    {
        return ($settings ?? $this->settings())->getRateLimitWindowMinutes() * 60;
    }

    public function limit(string $scope, ?SecuritySettings $settings = null): int
    {
        $settings ??= $this->settings();

        return match ($scope) {
            'contact' => $settings->getContactLimit(),
            'public_request' => $settings->getPublicRequestLimit(),
            'authenticated_request' => $settings->getAuthenticatedRequestLimit(),
            'registration' => $settings->getRegistrationLimit(),
            'account_action' => $settings->getAccountActionLimit(),
            'login' => $settings->getLoginLimit(),
            default => throw new \InvalidArgumentException('Périmètre de limitation inconnu.'),
        };
    }

    public function activationTtlHours(?SecuritySettings $settings = null): int
    {
        return ($settings ?? $this->settings())->getActivationTtlHours();
    }

    public function passwordResetTtlMinutes(?SecuritySettings $settings = null): int
    {
        return ($settings ?? $this->settings())->getPasswordResetTtlMinutes();
    }

    public function publicDeliveryTtlHours(?SecuritySettings $settings = null): int
    {
        return ($settings ?? $this->settings())->getPublicDeliveryTtlHours();
    }

    /** @return array<string, mixed> */
    public function effectiveConfiguration(?SecuritySettings $settings = null): array
    {
        $settings ??= $this->settings();

        return [
            'captchaEnabled' => $this->isCaptchaEnabled($settings),
            'captchaOrigin' => $this->captchaForceEnabled ? 'Environnement — protection imposée' : 'Administration',
            'rateLimitEnabled' => $this->isRateLimitEnabled($settings),
            'rateLimitOrigin' => $this->rateLimitForceEnabled ? 'Environnement — protection imposée' : 'Administration',
            'captchaDifficulty' => $this->captchaDifficulty(),
            'protectedForms' => [
                'Contact',
                'Demande publique',
                'Demande partenaire',
                'Demande agent',
                'Inscription',
                'Renvoi d’activation',
                'Mot de passe oublié',
            ],
            'attachmentExtensions' => ['PDF', 'JPEG', 'PNG', 'CSV', 'XLSX', 'GeoJSON', 'ZIP'],
        ];
    }
}
