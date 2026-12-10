<?php

declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Notification\Entity\MailNotification;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class MailNotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MailNotification::class);
    }

    /** @return list<MailNotification> */
    public function search(?string $eventType, ?string $status, int $limit = 100): array
    {
        $query = $this->createQueryBuilder('notification')->orderBy('notification.createdAt', 'DESC')->setMaxResults($limit);
        if ($eventType !== null && $eventType !== '') {
            $query->andWhere('notification.eventType = :event')->setParameter('event', $eventType);
        }
        if ($status !== null && $status !== '') {
            $query->andWhere('notification.status = :status')->setParameter('status', $status);
        }

        return $query->getQuery()->getResult();
    }
}
