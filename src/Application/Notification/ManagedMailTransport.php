<?php

declare(strict_types=1);

namespace App\Application\Notification;

use App\Domain\Notification\Entity\MailSettings;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\BodyRendererInterface;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class ManagedMailTransport
{
    public const ENVIRONMENT = 'environment';
    public const SMTP = 'smtp';
    public const GRAPH = 'graph';
    public const OFFICE365_SMTP_HOST = 'smtp.office365.com';

    private const LOCAL_RELAYS = ['127.0.0.1', 'localhost', 'mailer'];

    /** @var array{key: string, value: string, expiresAt: int}|null */
    private ?array $graphToken = null;

    public function __construct(
        private readonly MailConfigurationService $configuration,
        private readonly MailTransportCredentials $credentials,
        private readonly BodyRendererInterface $renderer,
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%app.sso.o365.tenant_id%')]
        private readonly string $ssoTenantId,
    ) {
    }

    /** @return array<string, string|int> */
    public function formData(MailSettings $settings): array
    {
        $options = $settings->getTransportOptions() ?? [];
        unset($options['credential']);

        return $options + [
            'mode' => self::ENVIRONMENT,
            'host' => self::OFFICE365_SMTP_HOST,
            'port' => 587,
            'encryption' => 'starttls',
            'timeout' => 10,
            'tenant' => $this->isUuid($this->ssoTenantId) ? $this->ssoTenantId : '',
            'mailbox' => '',
        ];
    }

    /** @return list<string> */
    public function allowedHosts(): array
    {
        return array_values(array_unique([self::OFFICE365_SMTP_HOST, ...array_map('strtolower', $this->configuration->allowedHosts())]));
    }

    /** @param array<string, mixed> $data */
    public function save(MailSettings $settings, #[\SensitiveParameter] array $data): void
    {
        $mode = $data['mode'] ?? self::ENVIRONMENT;
        if ($mode === self::ENVIRONMENT) {
            $settings->setTransportOptions(null);
            return;
        }

        $dsn = trim((string) ($data['dsn'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        if ($mode === self::SMTP && $dsn !== '') {
            $import = $this->importSmtpDsn($dsn);
            $password = $import['password'];
            unset($import['password']);
            $data = $import + $data;
        } elseif ($dsn !== '') {
            throw new \InvalidArgumentException('Le DSN est réservé au transport SMTP.');
        }

        $timeout = (int) ($data['timeout'] ?? 10);
        if ($timeout < 1 || $timeout > 30) {
            throw new \InvalidArgumentException('Le délai de connexion doit être compris entre 1 et 30 secondes.');
        }
        $options = match ($mode) {
            self::SMTP => $this->validateSmtp($data),
            self::GRAPH => $this->validateGraph($data),
            default => throw new \InvalidArgumentException('Transport de messagerie non pris en charge.'),
        };

        $previous = $settings->getTransportOptions() ?? [];
        if (strlen($password) > 4096) {
            throw new \InvalidArgumentException('Le secret de messagerie dépasse la taille maximale.');
        }
        if ($mode === self::GRAPH || ($options['username'] ?? '') !== '') {
            if ($password !== '') {
                $options['credential'] = $this->credentials->encrypt($password);
            } elseif (($previous['credential'] ?? '') !== '' && !array_diff_assoc($options, $previous)) {
                $options['credential'] = $previous['credential'];
            } else {
                throw new \InvalidArgumentException('Saisissez le secret associé à ces identifiants.');
            }
        } elseif ($password !== '') {
            throw new \InvalidArgumentException('Un secret SMTP nécessite un identifiant.');
        }

        $settings->setTransportOptions($options + ['timeout' => $timeout]);
    }

    /** @return array<string, string|int> */
    private function importSmtpDsn(#[\SensitiveParameter] string $dsn): array
    {
        $parts = parse_url($dsn);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['smtp', 'smtps'], true) || empty($parts['host'])
            || isset($parts['fragment']) || !in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw new \InvalidArgumentException('Saisissez un DSN SMTP ou SMTPS valide.');
        }

        parse_str($parts['query'] ?? '', $options);
        if (array_diff(array_keys($options), ['timeout', 'require_tls', 'auto_tls']) || array_filter($options, 'is_array')) {
            throw new \InvalidArgumentException('Options DSN admises : timeout, require_tls et auto_tls. La vérification TLS reste active.');
        }
        $implicit = strtolower($parts['scheme']) === 'smtps';
        $encryption = $implicit ? 'tls' : (($options['auto_tls'] ?? 'true') === 'false' ? 'none' : 'starttls');
        $data = [
            'host' => $parts['host'],
            'port' => $parts['port'] ?? ($implicit ? 465 : ($encryption === 'none' ? 25 : 587)),
            'encryption' => $encryption,
            'username' => rawurldecode($parts['user'] ?? ''),
            'password' => rawurldecode($parts['pass'] ?? ''),
        ];
        if (isset($options['timeout'])) {
            if (!ctype_digit($options['timeout'])) {
                throw new \InvalidArgumentException('Le timeout du DSN doit être un nombre entier de secondes.');
            }
            $data['timeout'] = (int) $options['timeout'];
        }

        return $data;
    }

    /** @param array<string, mixed> $data @return array<string, string|int> */
    private function validateSmtp(array $data): array
    {
        $host = strtolower(trim((string) ($data['host'] ?? '')));
        $allowedPorts = in_array($host, self::LOCAL_RELAYS, true) ? [25, 465, 587, 1025, 2525] : [25, 465, 587, 2525];
        $port = (int) ($data['port'] ?? 0);
        $encryption = $data['encryption'] ?? '';
        $username = trim((string) ($data['username'] ?? ''));
        if (!in_array($host, $this->allowedHosts(), true) || !preg_match('/^[a-z0-9][a-z0-9.-]*$/D', $host) || !in_array($port, $allowedPorts, true)) {
            throw new \InvalidArgumentException('Choisissez un serveur SMTP autorisé et un port de messagerie autorisé.');
        }
        if (!in_array($encryption, ['starttls', 'tls', 'none'], true) || ($encryption === 'none' && (!in_array($host, self::LOCAL_RELAYS, true) || $username !== ''))) {
            throw new \InvalidArgumentException('Un relais sans TLS doit être local et sans authentification.');
        }
        if (strlen($username) > 180 || preg_match('/[\x00-\x1F\x7F]/', $username)) {
            throw new \InvalidArgumentException('Identifiant SMTP invalide.');
        }

        return ['mode' => self::SMTP, 'host' => $host, 'port' => $port, 'encryption' => $encryption, 'username' => $username];
    }

    /** @param array<string, mixed> $data @return array<string, string> */
    private function validateGraph(array $data): array
    {
        $tenant = strtolower(trim((string) ($data['tenant'] ?? '')));
        $client = strtolower(trim((string) ($data['client'] ?? '')));
        $mailbox = strtolower(trim((string) ($data['mailbox'] ?? '')));
        if (!$this->isUuid($tenant) || !$this->isUuid($client) || !filter_var($mailbox, \FILTER_VALIDATE_EMAIL) || strlen($mailbox) > 180) {
            throw new \InvalidArgumentException('Renseignez le tenant, l’identifiant d’application Microsoft Entra et la boîte d’envoi.');
        }

        return ['mode' => self::GRAPH, 'tenant' => $tenant, 'client' => $client, 'mailbox' => $mailbox];
    }

    private function isUuid(string $value): bool
    {
        return preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $value) === 1;
    }

    public function testConnection(MailSettings $settings): void
    {
        $options = $settings->getTransportOptions() ?? throw new \LogicException('Aucun transport géré.');
        if ($options['mode'] === self::GRAPH) {
            $this->getGraphToken($options);
            return;
        }

        $transport = $this->smtp($options);
        try {
            $transport->start();
        } catch (\Throwable $exception) {
            throw new \RuntimeException($this->smtpError($exception));
        } finally {
            $transport->stop();
            $transport->getStream()->terminate();
        }
    }

    public function send(MailSettings $settings, Email $email): void
    {
        $options = $settings->getTransportOptions() ?? throw new \LogicException('Aucun transport géré.');
        $this->renderer->render($email);
        if ($options['mode'] === self::GRAPH) {
            $token = $this->getGraphToken($options);
            try {
                $response = $this->httpClient->request('POST', 'https://graph.microsoft.com/v1.0/users/'.rawurlencode((string) $options['mailbox']).'/sendMail', [
                    'auth_bearer' => $token,
                    'headers' => ['Content-Type' => 'text/plain'],
                    'body' => base64_encode($email->toString()),
                    'max_redirects' => 0,
                    'max_duration' => (int) $options['timeout'],
                    'extra' => ['trace_content' => false],
                ]);
                $status = $response->getStatusCode();
            } catch (\Throwable) {
                throw new \RuntimeException('Connexion à Microsoft Graph impossible. Vérifiez la disponibilité du service.');
            }
            if ($status !== 202) {
                throw new \RuntimeException(sprintf('Microsoft Graph a refusé l’envoi (HTTP %d). Vérifiez la boîte et les droits d’envoi.', $status));
            }
            return;
        }

        try {
            $this->smtp($options)->send($email);
        } catch (\Throwable $exception) {
            throw new \RuntimeException($this->smtpError($exception));
        }
    }

    /** @param array<string, string|int> $options */
    private function smtp(array $options): EsmtpTransport
    {
        $smtp = $this->validateSmtp($options);
        $transport = new EsmtpTransport($smtp['host'], $smtp['port'], $smtp['encryption'] === 'tls');
        $transport->setAutoTls($smtp['encryption'] === 'starttls');
        $transport->setRequireTls($smtp['encryption'] === 'starttls');
        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout((int) $options['timeout']);
        }
        if ($smtp['username'] !== '') {
            $transport->setUsername($smtp['username']);
            $transport->setPassword($this->credentials->decrypt((string) $options['credential']));
        }

        return $transport;
    }

    private function smtpError(\Throwable $exception): string
    {
        $code = (int) $exception->getCode();
        return ($code >= 400 && $code < 600 ? sprintf('Erreur SMTP %d. ', $code) : 'Connexion SMTP impossible. ')
            .'Vérifiez le serveur, le port, le chiffrement et les identifiants.';
    }

    /** @param array<string, string|int> $options */
    private function getGraphToken(array $options): string
    {
        $graph = $this->validateGraph($options);
        $key = $graph['tenant'].':'.$graph['client'].':'.$options['credential'];
        if ($this->graphToken !== null && $this->graphToken['key'] === $key && $this->graphToken['expiresAt'] > time() + 60) {
            return $this->graphToken['value'];
        }

        $secret = $this->credentials->decrypt((string) $options['credential']);
        try {
            $response = $this->httpClient->request('POST', 'https://login.microsoftonline.com/'.$graph['tenant'].'/oauth2/v2.0/token', [
                'body' => [
                    'client_id' => $graph['client'],
                    'client_secret' => $secret,
                    'scope' => 'https://graph.microsoft.com/.default',
                    'grant_type' => 'client_credentials',
                ],
                'max_redirects' => 0,
                'max_duration' => (int) $options['timeout'],
                'extra' => ['trace_content' => false],
            ]);
            $status = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (\Throwable) {
            throw new \RuntimeException('Connexion à Microsoft Entra impossible. Vérifiez le tenant et la disponibilité du service.');
        }
        if ($status !== 200 || !is_string($data['access_token'] ?? null) || $data['access_token'] === '') {
            throw new \RuntimeException(sprintf('Microsoft Entra a refusé l’authentification (HTTP %d). Vérifiez le tenant, l’application et le secret.', $status));
        }

        $this->graphToken = ['key' => $key, 'value' => $data['access_token'], 'expiresAt' => time() + (int) ($data['expires_in'] ?? 0)];

        return $data['access_token'];
    }
}
