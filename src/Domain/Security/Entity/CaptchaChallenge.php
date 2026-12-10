<?php

declare(strict_types=1);

namespace App\Domain\Security\Entity;

use App\Domain\Common\Entity\Traits\IdentifierTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'captcha_challenge')]
#[ORM\Index(name: 'idx_captcha_expires', columns: ['expires_at'])]
class CaptchaChallenge
{
    use IdentifierTrait;

    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $scope = '';

    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $sessionHash = '';

    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $salt = '';

    #[ORM\Column(type: Types::SMALLINT)]
    private int $difficulty = 16;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $consumedAt = null;

    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    private ?string $consumedSubmissionHash = null;
}
