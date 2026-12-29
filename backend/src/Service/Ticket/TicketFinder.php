<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooGroup;
use App\Dto\Odoo\OdooTicket;
use App\Dto\Ticket\GroupLists;
use App\Dto\Ticket\GroupRow;
use App\Dto\Ticket\GroupSearch;
use App\Dto\Ticket\GroupTickets;
use App\Dto\Ticket\TicketRow;
use App\Entity\GroupUsage;
use App\Entity\Ticket;
use App\Entity\TicketEntry;
use App\Entity\TicketFavorite;
use App\Entity\TicketGroup;
use App\Entity\User;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Repository\GroupUsageRepository;
use App\Repository\TicketEntryRepository;
use App\Repository\TicketFavoriteRepository;
use App\Service\Odoo\OdooAccount;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The ways to find a ticket, with the favorites, pinned and recently used groups of a user.
 */
final readonly class TicketFinder
{
    private const int GROUP_SEARCH_LIMIT = 15;
    private const int RECENT_GROUP_LIMIT = 5;

    public function __construct(
        private OdooAccount $odooAccount,
        private OdooTicketReader $ticketReader,
        private OdooGroupReader $groupReader,
        private TicketStore $ticketStore,
        private TicketFavoriteRepository $favoriteRepository,
        private GroupUsageRepository $usageRepository,
        private TicketEntryRepository $entryRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Without a call to Odoo, so favorites also work if it is not reachable.
     *
     * @return list<TicketRow>
     */
    public function getFavorites(User $user): array
    {
        $added = $this->getAddedTickets($user);

        return array_map(
            static fn (TicketFavorite $favorite): TicketRow => TicketRow::fromTicket($favorite->getTicket(), true, $added->has($favorite->getTicket()->getType(), $favorite->getTicket()->getOdooId())),
            $this->favoriteRepository->findOfUser($user),
        );
    }

    /**
     * @throws ApiProblemException if the ticket does not exist or the user may not read it
     * @throws OdooException
     */
    public function addFavorite(User $user, TicketType $type, int $odooId): void
    {
        if ($this->favoriteRepository->findOneOfUser($user, $type, $odooId) instanceof TicketFavorite) {
            return;
        }

        $ticket = $this->ticketStore->saveTicket($this->ticketReader->get($this->odooAccount->createClient($user), $type, $odooId));
        $this->entityManager->persist(new TicketFavorite($user, $ticket, $this->clock->now()));
        $this->entityManager->flush();
    }

    public function removeFavorite(User $user, TicketType $type, int $odooId): void
    {
        $favorite = $this->favoriteRepository->findOneOfUser($user, $type, $odooId);

        if ($favorite instanceof TicketFavorite) {
            $this->entityManager->remove($favorite);
            $this->entityManager->flush();
        }
    }

    /**
     * @return list<TicketRow>
     *
     * @throws OdooException
     */
    public function findRecentlyWorked(User $user): array
    {
        return $this->toRows($user, $this->ticketReader->findRecentlyWorked($this->odooAccount->createClient($user), $user->getOdooId()));
    }

    /**
     * @return list<TicketRow>
     *
     * @throws OdooException
     */
    public function findByNumber(User $user, int $number): array
    {
        return $this->toRows($user, $this->ticketReader->findByNumber($this->odooAccount->createClient($user), $number));
    }

    public function getGroups(User $user, TicketType $type): GroupLists
    {
        return new GroupLists(
            array_map(GroupRow::fromUsage(...), $this->usageRepository->findPinned($user, $type)),
            array_map(GroupRow::fromUsage(...), $this->usageRepository->findRecent($user, $type, self::RECENT_GROUP_LIMIT)),
        );
    }

    /**
     * @throws OdooException
     */
    public function searchGroups(User $user, TicketType $type, string $query): GroupSearch
    {
        $client = $this->odooAccount->createClient($user);
        $groups = $this->groupReader->search($client, $type, $query, self::GROUP_SEARCH_LIMIT);
        // Only counted if there can be more than the ones already found.
        $total = \count($groups) < self::GROUP_SEARCH_LIMIT ? \count($groups) : $this->groupReader->count($client, $type, $query);
        $pinnedIds = array_map(static fn (GroupUsage $usage): int => $usage->getTicketGroup()->getOdooId(), $this->usageRepository->findPinned($user, $type));

        return new GroupSearch(
            array_map(static fn (OdooGroup $group): GroupRow => GroupRow::fromOdoo($group, \in_array($group->odooId, $pinnedIds, true)), $groups),
            $total,
        );
    }

    /**
     * Opens a group and remembers it as recently used.
     *
     * @throws ApiProblemException if the group does not exist or the user may not read it
     * @throws OdooException
     */
    public function openGroup(User $user, TicketType $type, int $groupId, bool $onlyAssigned): GroupTickets
    {
        $client = $this->odooAccount->createClient($user);
        $group = $this->groupReader->get($client, $type, $groupId);
        $tickets = $this->ticketReader->findOpenInGroup($client, $type, $groupId, $onlyAssigned ? $user->getOdooId() : null);

        $usage = $this->saveUsage($user, $group);
        $usage->markUsed($this->clock->now());
        $this->entityManager->flush();

        return new GroupTickets(GroupRow::fromUsage($usage), $this->toRows($user, $tickets));
    }

    /**
     * @throws ApiProblemException if the group does not exist or the user may not read it
     * @throws OdooException
     */
    public function pinGroup(User $user, TicketType $type, int $groupId): void
    {
        $this->saveUsage($user, $this->groupReader->get($this->odooAccount->createClient($user), $type, $groupId))->setPinned(true);
        $this->entityManager->flush();
    }

    /**
     * Remembers a group as recently used, e.g. because it was chosen for a draft.
     *
     * @throws ApiProblemException if the group does not exist or the user may not read it
     * @throws OdooException
     */
    public function useGroup(User $user, TicketType $type, int $groupId): TicketGroup
    {
        $usage = $this->saveUsage($user, $this->groupReader->get($this->odooAccount->createClient($user), $type, $groupId));
        $usage->markUsed($this->clock->now());
        $this->entityManager->flush();

        return $usage->getTicketGroup();
    }

    public function unpinGroup(User $user, TicketType $type, int $groupId): void
    {
        $this->usageRepository->findOneOfUser($user, $type, $groupId)?->setPinned(false);
        $this->entityManager->flush();
    }

    private function saveUsage(User $user, OdooGroup $odooGroup): GroupUsage
    {
        $group = $this->ticketStore->saveGroup($odooGroup);
        $usage = $this->usageRepository->findOneOfUser($user, $odooGroup->type, $odooGroup->odooId);

        if (!$usage instanceof GroupUsage) {
            $usage = new GroupUsage($user, $group);
            $this->entityManager->persist($usage);
        }

        return $usage;
    }

    /**
     * @param list<OdooTicket> $tickets
     *
     * @return list<TicketRow>
     */
    private function toRows(User $user, array $tickets): array
    {
        $favorites = new TicketKeys(array_map(static fn (TicketFavorite $favorite): Ticket => $favorite->getTicket(), $this->favoriteRepository->findOfUser($user)));
        $added = $this->getAddedTickets($user);

        return array_map(
            static fn (OdooTicket $ticket): TicketRow => TicketRow::fromOdoo($ticket, $favorites->has($ticket->type, $ticket->odooId), $added->has($ticket->type, $ticket->odooId)),
            $tickets,
        );
    }

    private function getAddedTickets(User $user): TicketKeys
    {
        return new TicketKeys(array_map(static fn (TicketEntry $entry): Ticket => $entry->getTicket(), $this->entryRepository->findOfUser($user, false)));
    }
}
