<?php

declare(strict_types=1);

namespace App\Domain\Security\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'security_rate_limit')]
#[ORM\Index(name: 'idx_security_rate_limit_expires', columns: ['window_expires_at'])]
class SecurityRateLimit
{
    #[ORM\Id]
    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $limiterKey = '';

    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $scope = '';

    #[ORM\Column]
    private int $hits = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $windowExpiresAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;
}
