<?php

declare(strict_types=1);

namespace App\Application\Notification;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class MailTransportCredentials
{
    public function __construct(
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter] private readonly string $secret,
    ) {
    }

    public function encrypt(#[\SensitiveParameter] string $credential): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($credential, $nonce, $this->key()));
    }

    public function decrypt(#[\SensitiveParameter] string $ciphertext): string
    {
        $payload = base64_decode($ciphertext, true);
        if ($payload === false || strlen($payload) < \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + \SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new \RuntimeException('Le secret du transport est illisible. Saisissez-le à nouveau.');
        }

        $nonce = substr($payload, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $credential = sodium_crypto_secretbox_open(substr($payload, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->key());
        if ($credential === false) {
            throw new \RuntimeException('Le secret du transport est illisible. Saisissez-le à nouveau.');
        }

        return $credential;
    }

    private function key(): string
    {
        if ($this->secret === '') {
            throw new \RuntimeException('Le chiffrement des secrets de messagerie est indisponible.');
        }

        return hash_hmac('sha256', 'rdg-mail-transport-v1', $this->secret, true);
    }
}
