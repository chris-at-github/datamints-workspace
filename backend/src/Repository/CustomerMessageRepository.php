<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CustomerMessage;
use App\Entity\Ticket;
use App\Entity\User;
use App\Enum\OutgoingState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CustomerMessage>
 */
final class CustomerMessageRepository extends ServiceEntityRepository implements OutgoingMessageRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CustomerMessage::class);
    }

    /**
     * @return CustomerMessage|null the message that is not confirmed in Odoo
     */
    public function findUnposted(User $user, Ticket $ticket): ?CustomerMessage
    {
        return $this->createQueryBuilder('message')
            ->where('message.user = :user AND message.ticket = :ticket AND message.state <> :posted')
            ->setParameter('user', $user)
            ->setParameter('ticket', $ticket)
            ->setParameter('posted', OutgoingState::Posted)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<CustomerMessage> messages of a user that are not confirmed in Odoo
     */
    public function findUnpostedOfUser(User $user): array
    {
        return array_values($this->createQueryBuilder('message')
            ->where('message.user = :user AND message.state <> :posted')
            ->setParameter('user', $user)
            ->setParameter('posted', OutgoingState::Posted)
            ->getQuery()
            ->getResult());
    }

    /**
     * @return CustomerMessage|null also one that is sent by now
     */
    public function findOneOfAssistant(User $user, Ticket $ticket, string $hash, \DateTimeImmutable $since): ?CustomerMessage
    {
        return $this->createQueryBuilder('message')
            ->where('message.user = :user AND message.ticket = :ticket AND message.assistantHash = :hash AND message.createdAt >= :since')
            ->setParameter('user', $user)
            ->setParameter('ticket', $ticket)
            ->setParameter('hash', $hash)
            ->setParameter('since', $since)
            ->orderBy('message.id', \SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<CustomerMessage> the latest first, also those that are sent by now
     */
    public function findCreatedByAssistant(User $user, \DateTimeImmutable $since): array
    {
        return array_values($this->createQueryBuilder('message')
            ->addSelect('ticket')
            ->join('message.ticket', 'ticket')
            ->where('message.user = :user AND message.assistantHash IS NOT NULL AND message.createdAt >= :since')
            ->setParameter('user', $user)
            ->setParameter('since', $since)
            ->orderBy('message.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult());
    }

    public function findOneOfUser(User $user, int $id): ?CustomerMessage
    {
        return $this->findOneBy(['user' => $user, 'id' => $id]);
    }

    public function lockOneOfUser(User $user, int $id): ?CustomerMessage
    {
        return $this->createQueryBuilder('message')
            ->where('message.user = :user AND message.id = :id')
            ->setParameter('user', $user)
            ->setParameter('id', $id)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }
}
