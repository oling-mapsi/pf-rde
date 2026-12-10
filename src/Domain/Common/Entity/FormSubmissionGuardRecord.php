<?php

declare(strict_types=1);

namespace App\Domain\Common\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'form_submission_guard')]
class FormSubmissionGuardRecord
{
    #[ORM\Id]
    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $scope;

    #[ORM\Id]
    #[ORM\Column(type: Types::STRING, length: 36)]
    private string $token;

    #[ORM\Column(type: Types::STRING, length: 16)]
    private string $status = 'processing';

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $resultReference = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;
}
