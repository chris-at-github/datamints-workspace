<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TicketFavorite;
use App\Entity\User;
use App\Enum\TicketType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TicketFavorite>
 */
final class TicketFavoriteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TicketFavorite::class);
    }

    /**
     * @return list<TicketFavorite> in the order they were added
     */
    public function findOfUser(User $user): array
    {
        return array_values($this->createUserQuery($user)->orderBy('favorite.id')->getQuery()->getResult());
    }

    public function findOneOfUser(User $user, TicketType $type, int $odooId): ?TicketFavorite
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
        return $this->createQueryBuilder('favorite')
            ->addSelect('ticket', 'ticketGroup')
            ->join('favorite.ticket', 'ticket')
            ->leftJoin('ticket.ticketGroup', 'ticketGroup')
            ->where('favorite.user = :user')
            ->setParameter('user', $user);
    }
}
