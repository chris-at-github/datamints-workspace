<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\TicketFile;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TicketFile>
 */
final class TicketFileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TicketFile::class);
    }

    /**
     * @return list<TicketFile> in the order of the upload
     */
    public function findOfDraft(TicketDraft $draft): array
    {
        return $this->findBy(['draft' => $draft], ['id' => 'ASC']);
    }

    /**
     * @return list<TicketFile> in the order of the upload
     */
    public function findOfTicket(User $user, Ticket $ticket): array
    {
        return $this->findBy(['user' => $user, 'ticket' => $ticket], ['id' => 'ASC']);
    }

    /**
     * Reads the files again and locks them until the end of the transaction.
     *
     * @return list<TicketFile> in the order of the upload
     */
    public function lockOfTicket(User $user, Ticket $ticket): array
    {
        return $this->lock($this->createQueryBuilder('file')
            ->where('file.user = :user AND file.ticket = :ticket')
            ->setParameter('user', $user)
            ->setParameter('ticket', $ticket));
    }

    /**
     * Reads the file again and locks it until the end of the transaction.
     */
    public function lockOneOfUser(User $user, int $id): ?TicketFile
    {
        return $this->lock($this->createQueryBuilder('file')
            ->where('file.user = :user AND file.id = :id')
            ->setParameter('user', $user)
            ->setParameter('id', $id))[0] ?? null;
    }

    /**
     * @return list<TicketFile>
     */
    private function lock(QueryBuilder $query): array
    {
        return array_values($query
            ->orderBy('file.id', \SortDirection::Ascending)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult());
    }
}
