<?php

declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Notification\Entity\MailSettings;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class MailSettingsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MailSettings::class);
    }

    public function findCurrent(): ?MailSettings
    {
        return $this->findOneBy([], ['id' => 'ASC']);
    }
}
