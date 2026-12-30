<?php

declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Access\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function findActiveByEmail(string $email): ?User
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.email = :email')
            ->andWhere('u.isActive = :active')
            ->setParameter('email', strtolower(trim($email)))
            ->setParameter('active', true)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function createRequestAssigneeQueryBuilder(?User $currentAssignee): QueryBuilder
    {
        return $this->createQueryBuilder('u')
            ->select('DISTINCT u')
            ->leftJoin('u.roles', 'r')
            ->where('(u.isActive = true AND r.code IN (:roles)) OR u.id = :currentAssignee')
            ->setParameter('roles', ['ROLE_MANAGER', 'ROLE_ADMIN', 'ROLE_GOD'])
            ->setParameter('currentAssignee', $currentAssignee?->getId())
            ->orderBy('u.displayName', 'ASC')
            ->addOrderBy('u.email', 'ASC');
    }

    public function findOneByEmailVerificationTokenHash(string $tokenHash): ?User
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.emailVerificationTokenHash = :tokenHash')
            ->setParameter('tokenHash', trim($tokenHash))
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneByPasswordResetTokenHash(string $tokenHash): ?User
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.passwordResetTokenHash = :tokenHash')
            ->setParameter('tokenHash', trim($tokenHash))
            ->getQuery()
            ->getOneOrNullResult();
    }
}
