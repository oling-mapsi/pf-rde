<?php

declare(strict_types=1);

namespace App\Application\Notification;

use App\Domain\Notification\Entity\MailSettings;

final class SmtpDiagnosticService
{
    public function __construct(
        private readonly MailConfigurationService $configuration,
        private readonly MailErrorSanitizer $sanitizer,
        private readonly ManagedMailTransport $managedTransport,
    ) {
    }

    /** @return array{success: bool, message: string} */
    public function testConnection(?MailSettings $settings = null): array
    {
        $settings ??= $this->configuration->settings();
        if ($settings->getTransportOptions() !== null) {
            try {
                $this->managedTransport->testConnection($settings);
                $graph = $settings->getTransportOptions()['mode'] === ManagedMailTransport::GRAPH;

                return ['success' => true, 'message' => $graph
                    ? 'Authentification Microsoft Entra réussie. Envoyez ensuite un email de test pour vérifier les droits sur la boîte.'
                    : 'Connexion SMTP réussie avec les réglages enregistrés.'];
            } catch (\Throwable $exception) {
                return ['success' => false, 'message' => $this->sanitizer->sanitize($exception)];
            }
        }

        $parts = parse_url($this->configuration->mailerDsn()) ?: [];
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($scheme, ['smtp', 'smtps'], true) || $host === '') {
            return ['success' => false, 'message' => 'Le transport effectif n’est pas un transport SMTP testable.'];
        }
        if (!in_array($host, array_map('strtolower', $this->configuration->allowedHosts()), true)) {
            return ['success' => false, 'message' => 'La destination SMTP n’est pas autorisée par APP_MAILER_ALLOWED_HOSTS.'];
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'smtps' ? 465 : 25));
        parse_str((string) ($parts['query'] ?? ''), $query);
        $timeout = min(15.0, max(1.0, (float) ($query['timeout'] ?? 10.0)));
        $target = sprintf('%s://%s:%d', $scheme === 'smtps' ? 'ssl' : 'tcp', $host, $port);

        try {
            $socket = @stream_socket_client($target, $errorCode, $errorMessage, $timeout);
            if (!is_resource($socket)) {
                throw new \RuntimeException(sprintf('Connexion refusée (%d) : %s', $errorCode, $errorMessage));
            }
            stream_set_timeout($socket, (int) ceil($timeout));
            $banner = (string) fgets($socket, 512);
            if (!str_starts_with($banner, '220')) {
                throw new \RuntimeException('Le serveur n’a pas retourné une bannière SMTP 220 valide.');
            }
            fwrite($socket, "EHLO routes-guadeloupe.local\r\n");
            $response = '';
            while (($line = fgets($socket, 512)) !== false) {
                $response .= $line;
                if (preg_match('/^250\s/', $line) === 1) {
                    break;
                }
                if (strlen($response) > 8192) {
                    break;
                }
            }
            fwrite($socket, "QUIT\r\n");
            fclose($socket);
            if (!str_starts_with($response, '250')) {
                throw new \RuntimeException('Le serveur SMTP n’a pas accepté la commande EHLO.');
            }

            return ['success' => true, 'message' => 'Connexion SMTP et dialogue EHLO réussis.'];
        } catch (\Throwable $exception) {
            return ['success' => false, 'message' => $this->sanitizer->sanitize($exception)];
        }
    }
}
