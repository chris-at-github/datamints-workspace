<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CustomerMessage;
use App\Entity\TicketEntry;
use App\Entity\TicketFile;
use App\Entity\TicketNote;
use App\Entity\User;
use App\Enum\OutgoingState;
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

    /**
     * @return list<TicketEntry> the latest activity first
     */
    public function findReleased(User $user, ?string $number = null, ?TicketType $type = null): array
    {
        $query = $this->createUserQuery($user)
            ->andWhere('entry.releasedAt IS NOT NULL')
            ->orderBy('entry.lastActivityAt', \SortDirection::Descending)
            ->addOrderBy('entry.id', \SortDirection::Descending);

        if (null !== $number) {
            $query->andWhere('ticket.number = :number')->setParameter('number', $number);
        }

        if ($type instanceof TicketType) {
            $query->andWhere('ticket.type = :type')->setParameter('type', $type);
        }

        return array_values($query->getQuery()->getResult());
    }

    /**
     * Without tickets that have files or notes waiting for Odoo. Entities that are already loaded stay as they are.
     */
    public function archiveInactive(User $user, \DateTimeImmutable $activeSince, \DateTimeImmutable $now): void
    {
        $this->getEntityManager()
            ->createQuery(\sprintf(<<<'DQL'
                UPDATE %s entry SET entry.archivedAt = :now, entry.releasedAt = NULL
                WHERE entry.user = :user AND entry.archivedAt IS NULL AND entry.lastActivityAt < :activeSince
                AND NOT EXISTS (SELECT file.id FROM %s file WHERE file.user = entry.user AND file.ticket = entry.ticket)
                AND NOT EXISTS (SELECT note.id FROM %s note WHERE note.user = entry.user AND note.ticket = entry.ticket AND note.state <> :posted)
                AND NOT EXISTS (SELECT message.id FROM %s message WHERE message.user = entry.user AND message.ticket = entry.ticket AND message.state <> :posted)
                DQL, TicketEntry::class, TicketFile::class, TicketNote::class, CustomerMessage::class))
            ->setParameter('posted', OutgoingState::Posted)
            ->setParameter('now', $now)
            ->setParameter('user', $user)
            ->setParameter('activeSince', $activeSince)
            ->execute();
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
