<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TicketRevision;
use App\Entity\User;
use App\Enum\TicketType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TicketRevision>
 */
final class TicketRevisionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TicketRevision::class);
    }

    /**
     * @return list<TicketRevision> the latest first
     */
    public function findOfTicket(User $user, TicketType $type, int $odooId): array
    {
        return array_values($this->createQueryBuilder('revision')
            ->join('revision.ticket', 'ticket')
            ->where('revision.user = :user AND ticket.type = :type AND ticket.odooId = :odooId')
            ->setParameter('user', $user)
            ->setParameter('type', $type)
            ->setParameter('odooId', $odooId)
            ->orderBy('revision.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult());
    }

    /**
     * There is no scheduler, so this runs whenever revisions are used.
     */
    public function deleteExpired(\DateTimeImmutable $now): void
    {
        $this->createQueryBuilder('revision')
            ->delete()
            ->where('revision.createdAt <= :limit')
            ->setParameter('limit', $now->modify('-'.TicketRevision::LIFETIME))
            ->getQuery()
            ->execute();
    }
}
