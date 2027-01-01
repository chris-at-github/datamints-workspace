<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\FileUpload;
use App\Entity\OutgoingMessage;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\TicketFile;
use App\Entity\User;
use App\Enum\MessageKind;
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
    public function findOfMessage(OutgoingMessage $message): array
    {
        $field = match ($message->getKind()) {
            MessageKind::Note => 'note',
            MessageKind::CustomerMessage => 'customerMessage',
        };

        return $this->findBy([$field => $message], ['id' => 'ASC']);
    }

    public function findOneOfUpload(FileUpload $upload): ?TicketFile
    {
        return $this->findOneBy(['upload' => $upload]);
    }

    /**
     * Without the files of notes.
     *
     * @return list<TicketFile> in the order of the upload
     */
    public function findOfTicket(User $user, Ticket $ticket): array
    {
        return $this->findBy(['user' => $user, 'ticket' => $ticket], ['id' => 'ASC']);
    }

    /**
     * @return list<int> ids of the tickets with files that are not in Odoo yet, without the files of notes
     */
    public function findTicketIdsOfUser(User $user): array
    {
        return array_values(array_map(intval(...), $this->createQueryBuilder('file')
            ->select('DISTINCT IDENTITY(file.ticket)')
            ->where('file.user = :user AND file.ticket IS NOT NULL')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleColumnResult()));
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
