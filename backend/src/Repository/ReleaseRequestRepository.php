<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ReleaseRequest;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReleaseRequest>
 */
final class ReleaseRequestRepository extends ServiceEntityRepository
{
    private const string LIFETIME = '-24 hours';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReleaseRequest::class);
    }

    /**
     * @return list<ReleaseRequest> the latest first
     */
    public function findOpen(User $user, \DateTimeImmutable $now): array
    {
        return array_values($this->createOpenQuery($user, $now)
            ->orderBy('request.createdAt', \SortDirection::Descending)
            ->addOrderBy('request.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult());
    }

    public function findOneOpen(User $user, int $id, \DateTimeImmutable $now): ?ReleaseRequest
    {
        return $this->createOpenQuery($user, $now)
            ->andWhere('request.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Also a rejected one.
     */
    public function findOneByNumber(User $user, string $number): ?ReleaseRequest
    {
        return $this->findOneBy(['user' => $user, 'number' => $number]);
    }

    public function deleteByNumber(User $user, string $number): void
    {
        $this->getEntityManager()
            ->createQuery('DELETE FROM '.ReleaseRequest::class.' request WHERE request.user = :user AND request.number = :number')
            ->execute(['user' => $user, 'number' => $number]);
    }

    public function deleteExpired(\DateTimeImmutable $now): void
    {
        $this->getEntityManager()
            ->createQuery('DELETE FROM '.ReleaseRequest::class.' request WHERE request.createdAt < :limit')
            ->execute(['limit' => $now->modify(self::LIFETIME)]);
    }

    private function createOpenQuery(User $user, \DateTimeImmutable $now): QueryBuilder
    {
        return $this->createQueryBuilder('request')
            ->andWhere('request.user = :user')
            ->andWhere('request.rejectedAt IS NULL')
            ->andWhere('request.createdAt >= :limit')
            ->setParameter('user', $user)
            ->setParameter('limit', $now->modify(self::LIFETIME));
    }
}
