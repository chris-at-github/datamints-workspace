<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\User;
use App\Enum\TicketDraftState;
use App\Enum\TicketType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TicketDraft>
 */
final class TicketDraftRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TicketDraft::class);
    }

    /**
     * Drafts whose ticket is not in the list yet.
     *
     * @return list<TicketDraft> the latest activity first
     */
    public function findOfUser(User $user, bool $archived): array
    {
        return array_values($this->createQueryBuilder('draft')
            ->addSelect('targetGroup', 'parent', 'parentGroup')
            ->leftJoin('draft.targetGroup', 'targetGroup')
            ->leftJoin('draft.parent', 'parent')
            ->leftJoin('parent.ticketGroup', 'parentGroup')
            ->where('draft.user = :user AND draft.ticket IS NULL')
            ->andWhere($archived ? 'draft.archivedAt IS NOT NULL' : 'draft.archivedAt IS NULL')
            ->setParameter('user', $user)
            ->orderBy('draft.lastActivityAt', \SortDirection::Descending)
            ->addOrderBy('draft.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult());
    }

    /**
     * Subtasks of Claude that are not confirmed in Odoo, or active since then.
     *
     * @return list<TicketDraft> the latest first
     */
    public function findSubtasksOfClaude(User $user, Ticket $parent, \DateTimeImmutable $activeSince): array
    {
        return array_values($this->createQueryBuilder('draft')
            ->where('draft.user = :user AND draft.parent = :parent AND draft.byAssistant = true')
            ->andWhere('draft.state IN (:unconfirmed) OR draft.lastActivityAt >= :since')
            ->setParameter('user', $user)
            ->setParameter('parent', $parent)
            ->setParameter('unconfirmed', [TicketDraftState::Creating, TicketDraftState::Unclear])
            ->setParameter('since', $activeSince)
            ->orderBy('draft.id', \SortDirection::Descending)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult());
    }

    /**
     * New tickets Claude has prepared since then.
     *
     * @return list<TicketDraft> the latest first
     */
    public function findCreatedByAssistant(User $user, \DateTimeImmutable $since): array
    {
        return array_values($this->createQueryBuilder('draft')
            ->where('draft.user = :user AND draft.assistantHash IS NOT NULL AND draft.createdAt >= :since')
            ->setParameter('user', $user)
            ->setParameter('since', $since)
            ->orderBy('draft.id', \SortDirection::Descending)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult());
    }

    public function findOneOfUser(User $user, int $id): ?TicketDraft
    {
        return $this->findOneBy(['user' => $user, 'id' => $id]);
    }

    /**
     * The draft a ticket was created from.
     */
    public function findOneByTicket(User $user, TicketType $type, int $odooId): ?TicketDraft
    {
        return $this->createQueryBuilder('draft')
            ->join('draft.ticket', 'ticket')
            ->where('draft.user = :user AND ticket.type = :type AND ticket.odooId = :odooId')
            ->setParameter('user', $user)
            ->setParameter('type', $type)
            ->setParameter('odooId', $odooId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Record ids of the tickets that belong to a draft, also those that could not be read yet.
     *
     * @return list<int>
     */
    public function findCreatedOdooIds(User $user, TicketType $type): array
    {
        $drafts = $this->createQueryBuilder('draft')
            ->where('draft.user = :user AND draft.odooId IS NOT NULL')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();

        return array_values(array_filter(array_map(
            static fn (TicketDraft $draft): ?int => $draft->getTargetType() === $type ? $draft->getOdooId() : null,
            $drafts,
        ), \is_int(...)));
    }
}
