<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\McpCall;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\User;
use App\Enum\TicketType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<McpCall>
 */
final class McpCallRepository extends ServiceEntityRepository
{
    private const string LIFETIME = '-90 days';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, McpCall::class);
    }

    /**
     * Calls that led to no ticket belong to every ticket with their number.
     *
     * @return list<McpCall> the latest first
     */
    public function findOfTicket(User $user, TicketType $type, int $odooId, string $number, int $limit): array
    {
        return array_values($this->createQueryBuilder('call')
            ->leftJoin('call.ticket', 'ticket')
            ->where('call.user = :user')
            ->andWhere('(ticket.type = :type AND ticket.odooId = :odooId) OR (call.ticket IS NULL AND call.number = :number)')
            ->setParameter('user', $user)
            ->setParameter('type', $type)
            ->setParameter('odooId', $odooId)
            ->setParameter('number', $number)
            ->orderBy('call.id', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult());
    }

    /**
     * @return list<McpCall> the latest first
     */
    public function findOfDraft(TicketDraft $draft, int $limit): array
    {
        return $this->findBy(['draft' => $draft], ['id' => 'DESC'], $limit);
    }

    /**
     * The draft became this ticket.
     */
    public function moveToTicket(TicketDraft $draft, Ticket $ticket): void
    {
        $this->createQueryBuilder('call')
            ->update()
            ->set('call.ticket', ':ticket')
            ->where('call.draft = :draft')
            ->setParameter('ticket', $ticket)
            ->setParameter('draft', $draft)
            ->getQuery()
            ->execute();
    }

    public function deleteExpired(\DateTimeImmutable $now): void
    {
        $this->createQueryBuilder('call')
            ->delete()
            ->where('call.createdAt < :limit')
            ->setParameter('limit', $now->modify(self::LIFETIME))
            ->getQuery()
            ->execute();
    }
}
