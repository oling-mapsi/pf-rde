<?php

declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Security\Entity\SecuritySettings;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class SecuritySettingsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SecuritySettings::class);
    }

    public function findCurrent(): ?SecuritySettings
    {
        return $this->findOneBy([], ['id' => 'ASC']);
    }
}
