<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\TicketType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TicketEntry>
 */
final class TicketEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TicketEntry::class);
    }

    /**
     * @return list<TicketEntry> the latest activity first
     */
    public function findOfUser(User $user, bool $archived): array
    {
        return array_values($this->createUserQuery($user)
            ->andWhere($archived ? 'entry.archivedAt IS NOT NULL' : 'entry.archivedAt IS NULL')
            ->orderBy('entry.lastActivityAt', \SortDirection::Descending)
            ->addOrderBy('entry.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult());
    }

    public function findOneOfUser(User $user, TicketType $type, int $odooId): ?TicketEntry
    {
        return $this->createUserQuery($user)
            ->andWhere('ticket.type = :type AND ticket.odooId = :odooId')
            ->setParameter('type', $type)
            ->setParameter('odooId', $odooId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function createUserQuery(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('entry')
            ->addSelect('ticket', 'ticketGroup')
            ->join('entry.ticket', 'ticket')
            ->leftJoin('ticket.ticketGroup', 'ticketGroup')
            ->where('entry.user = :user')
            ->setParameter('user', $user);
    }
}
