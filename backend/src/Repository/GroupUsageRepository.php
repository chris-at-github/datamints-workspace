<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\GroupUsage;
use App\Entity\User;
use App\Enum\TicketType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GroupUsage>
 */
final class GroupUsageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GroupUsage::class);
    }

    /**
     * @return list<GroupUsage> by name
     */
    public function findPinned(User $user, TicketType $type): array
    {
        return array_values($this->createUserQuery($user, $type)
            ->andWhere('usage.pinned = true')
            ->orderBy('ticketGroup.name')
            ->getQuery()
            ->getResult());
    }

    /**
     * @return list<GroupUsage> without the pinned ones, the latest first
     */
    public function findRecent(User $user, TicketType $type, int $limit): array
    {
        return array_values($this->createUserQuery($user, $type)
            ->andWhere('usage.pinned = false AND usage.lastUsedAt IS NOT NULL')
            ->orderBy('usage.lastUsedAt', \SortDirection::Descending)
            ->addOrderBy('usage.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult());
    }

    public function findOneOfUser(User $user, TicketType $type, int $odooId): ?GroupUsage
    {
        return $this->createUserQuery($user, $type)
            ->andWhere('ticketGroup.odooId = :odooId')
            ->setParameter('odooId', $odooId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function createUserQuery(User $user, TicketType $type): QueryBuilder
    {
        return $this->createQueryBuilder('usage')
            ->addSelect('ticketGroup')
            ->join('usage.ticketGroup', 'ticketGroup')
            ->where('usage.user = :user AND ticketGroup.type = :type')
            ->setParameter('user', $user)
            ->setParameter('type', $type);
    }
}
