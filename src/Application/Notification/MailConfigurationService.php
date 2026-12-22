<?php

declare(strict_types=1);

namespace App\Application\Notification;

use App\Domain\Notification\Entity\MailSettings;
use App\Infrastructure\Repository\MailSettingsRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;

final class MailConfigurationService
{
    /** @param list<string> $allowedHosts */
    public function __construct(
        private readonly MailSettingsRepository $settingsRepository,
        #[Autowire('%env(string:MAILER_DSN)%')]
        private readonly string $mailerDsn,
        #[Autowire('%env(string:APP_REGISTRATION_FROM_EMAIL)%')]
        private readonly string $environmentFromEmail,
        #[Autowire('%app.mailer.allowed_hosts%')]
        private readonly array $allowedHosts,
        #[Autowire('%app.mailer.force_disabled%')]
        private readonly bool $forceDisabled,
        #[Autowire('%env(string:DEFAULT_URI)%')]
        private readonly string $defaultUri,
    ) {
    }

    public function settings(): MailSettings
    {
        return $this->settingsRepository->findCurrent() ?? new MailSettings();
    }

    public function isEnabled(?MailSettings $settings = null): bool
    {
        return !$this->forceDisabled && ($settings ?? $this->settings())->isEnabled();
    }

    public function isTestAllowed(): bool
    {
        return !$this->forceDisabled;
    }

    public function fromEmail(?MailSettings $settings = null): string
    {
        $settings ??= $this->settings();
        $transport = $settings->getTransportOptions();
        if (($transport['mode'] ?? null) === ManagedMailTransport::GRAPH) {
            return (string) $transport['mailbox'];
        }

        return $settings->getFromEmail() ?: $this->environmentFromEmail;
    }

    public function fromName(?MailSettings $settings = null): string
    {
        return ($settings ?? $this->settings())->getFromName() ?: 'Routes de Guadeloupe';
    }

    public function replyToEmail(?MailSettings $settings = null): ?string
    {
        return ($settings ?? $this->settings())->getReplyToEmail();
    }

    /** @return list<string> */
    public function recipients(string $channel, ?MailSettings $settings = null): array
    {
        $settings ??= $this->settings();
        $specific = match ($channel) {
            'public_request' => $settings->getPublicRequestRecipients(),
            'agent_request' => $settings->getAgentRequestRecipients(),
            'partner_request' => $settings->getPartnerRequestRecipients(),
            'contact' => $settings->getContactRecipients(),
            'admin' => $settings->getAdminRecipients(),
            default => null,
        };

        return $this->parseRecipients($specific ?: $settings->getSigRecipients());
    }

    public function contactAddress(?MailSettings $settings = null): string
    {
        $settings ??= $this->settings();
        return $settings->getReplyToEmail()
            ?: ($this->recipients('contact', $settings)[0] ?? $this->fromEmail($settings));
    }

    /** @return list<string> */
    public function parseRecipients(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        $recipients = [];
        foreach (preg_split('/[,;\s]+/', $value) ?: [] as $email) {
            $email = strtolower(trim($email));
            if ($email === '') {
                continue;
            }
            new Address($email);
            $recipients[$email] = true;
        }

        return array_keys($recipients);
    }

    /** @return array<string, mixed> */
    public function effectiveConfiguration(?MailSettings $settings = null): array
    {
        $settings ??= $this->settings();
        $parts = parse_url($this->mailerDsn) ?: [];
        $scheme = strtolower((string) ($parts['scheme'] ?? 'unknown'));
        $host = strtolower((string) ($parts['host'] ?? ''));
        parse_str((string) ($parts['query'] ?? ''), $query);

        $configuration = [
            'enabled' => $this->isEnabled($settings),
            'enabledOrigin' => $this->forceDisabled ? 'Variable d’environnement' : 'Administration',
            'transportType' => $scheme,
            'host' => $host !== '' ? $host : null,
            'port' => $parts['port'] ?? ($scheme === 'smtps' ? 465 : ($scheme === 'smtp' ? 25 : null)),
            'encryption' => $scheme === 'smtps' ? 'TLS implicite' : ($scheme === 'smtp' ? 'STARTTLS automatique si disponible' : 'Sans objet'),
            'authentication' => isset($parts['user']) && (string) $parts['user'] !== '',
            'username' => isset($parts['user']) ? $this->mask((string) $parts['user']) : null,
            'secretConfigured' => isset($parts['pass']) && (string) $parts['pass'] !== '',
            'timeout' => isset($query['timeout']) ? (float) $query['timeout'] : 10.0,
            'transportOrigin' => 'Transport du serveur (MAILER_DSN)',
            'hostAllowed' => $host === '' || in_array($host, array_map('strtolower', $this->allowedHosts), true),
            'fromEmail' => $this->fromEmail($settings),
            'fromEmailOrigin' => $settings->getFromEmail() ? 'Administration' : 'APP_REGISTRATION_FROM_EMAIL',
            'fromName' => $this->fromName($settings),
            'replyToEmail' => $this->replyToEmail($settings),
            'defaultUri' => rtrim($this->defaultUri, '/'),
        ];

        $transport = $settings->getTransportOptions();
        if ($transport === null) {
            return $configuration;
        }

        $graph = $transport['mode'] === ManagedMailTransport::GRAPH;

        return array_replace($configuration, [
            'transportType' => $graph ? 'Microsoft Graph' : 'SMTP',
            'transportOrigin' => 'Administration',
            'host' => $graph ? 'graph.microsoft.com' : $transport['host'],
            'port' => $graph ? 443 : $transport['port'],
            'encryption' => $graph ? 'HTTPS' : match ($transport['encryption']) {
                'tls' => 'TLS implicite',
                'starttls' => 'STARTTLS obligatoire',
                default => 'Relais local sans TLS',
            },
            'authentication' => isset($transport['credential']),
            'username' => $graph || empty($transport['username']) ? null : $this->mask((string) $transport['username']),
            'secretConfigured' => isset($transport['credential']),
            'timeout' => $transport['timeout'],
            'hostAllowed' => $graph || in_array($transport['host'], [ManagedMailTransport::OFFICE365_SMTP_HOST, ...array_map('strtolower', $this->allowedHosts)], true),
            'fromEmailOrigin' => $graph ? 'Boîte d’envoi Microsoft 365' : $configuration['fromEmailOrigin'],
        ]);
    }

    public function mailerDsn(): string
    {
        return $this->mailerDsn;
    }

    /** @return list<string> */
    public function allowedHosts(): array
    {
        return $this->allowedHosts;
    }

    private function mask(string $value): string
    {
        $decoded = rawurldecode($value);
        return mb_substr($decoded, 0, 1).str_repeat('•', max(3, mb_strlen($decoded) - 1));
    }
}
