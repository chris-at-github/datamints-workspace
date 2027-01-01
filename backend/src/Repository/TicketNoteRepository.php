<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Ticket;
use App\Entity\TicketNote;
use App\Entity\User;
use App\Enum\TicketNoteState;
use App\Enum\TicketType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TicketNote>
 */
final class TicketNoteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TicketNote::class);
    }

    /**
     * @return list<TicketNote> notes that are not confirmed in Odoo, the oldest first
     */
    public function findUnposted(User $user, Ticket $ticket): array
    {
        return array_values($this->createQueryBuilder('note')
            ->where('note.user = :user AND note.ticket = :ticket AND note.state <> :posted')
            ->setParameter('user', $user)
            ->setParameter('ticket', $ticket)
            ->setParameter('posted', TicketNoteState::Posted)
            ->orderBy('note.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult());
    }

    /**
     * @return list<int> ids of the tickets with notes that are not confirmed in Odoo
     */
    public function findTicketIdsWithUnposted(User $user): array
    {
        return array_values(array_map(intval(...), $this->createQueryBuilder('note')
            ->select('DISTINCT IDENTITY(note.ticket)')
            ->where('note.user = :user AND note.state <> :posted')
            ->setParameter('user', $user)
            ->setParameter('posted', TicketNoteState::Posted)
            ->getQuery()
            ->getSingleColumnResult()));
    }

    /**
     * Notes of Claude that are not confirmed in Odoo, or were since then.
     *
     * @return list<TicketNote> the latest first
     */
    public function findOfClaude(User $user, Ticket $ticket, \DateTimeImmutable $postedSince): array
    {
        return array_values($this->createQueryBuilder('note')
            ->where('note.user = :user AND note.ticket = :ticket AND note.assistantTextHash IS NOT NULL')
            ->andWhere('note.state <> :posted OR note.postedAt >= :since')
            ->setParameter('user', $user)
            ->setParameter('ticket', $ticket)
            ->setParameter('posted', TicketNoteState::Posted)
            ->setParameter('since', $postedSince)
            ->orderBy('note.id', \SortDirection::Descending)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult());
    }

    /**
     * @return list<int> ids of the messages in Odoo that Claude wrote for the user
     */
    public function findMessageIdsOfClaude(User $user, TicketType $type, int $odooId): array
    {
        return array_values(array_map(intval(...), $this->createQueryBuilder('note')
            ->select('note.odooMessageId')
            ->join('note.ticket', 'ticket')
            ->where('note.user = :user AND ticket.type = :type AND ticket.odooId = :odooId')
            ->andWhere('note.assistantTextHash IS NOT NULL AND note.odooMessageId IS NOT NULL')
            ->setParameter('user', $user)
            ->setParameter('type', $type)
            ->setParameter('odooId', $odooId)
            ->getQuery()
            ->getSingleColumnResult()));
    }

    public function findOneOfUser(User $user, int $id): ?TicketNote
    {
        return $this->findOneBy(['user' => $user, 'id' => $id]);
    }

    /**
     * Reads the note again and locks it until the end of the transaction.
     */
    public function lockOneOfUser(User $user, int $id): ?TicketNote
    {
        return $this->createQueryBuilder('note')
            ->where('note.user = :user AND note.id = :id')
            ->setParameter('user', $user)
            ->setParameter('id', $id)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }
}
