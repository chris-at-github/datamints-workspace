<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Repository\ReleaseRequestRepository;
use App\Repository\TicketEntryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The tickets a user has released for the own Claude. Nobody else's Claude can use such a release.
 */
final readonly class TicketReleases
{
    public function __construct(
        private TicketEditor $editor,
        private TicketEntryRepository $entryRepository,
        private ReleaseRequestRepository $requestRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ApiProblemException if the ticket is not in the list, or archived
     */
    public function setReleased(User $user, TicketType $type, int $odooId, bool $released): void
    {
        $entry = $this->editor->getEditableEntry($user, $type, $odooId);

        if ($released) {
            $this->release($entry);
        } else {
            $entry->endRelease();
        }

        $this->entityManager->flush();
    }

    /**
     * Also ends a request for the number, however the ticket was released. The caller flushes the entity manager.
     */
    public function release(TicketEntry $entry): void
    {
        $entry->release($this->clock->now());
        $this->requestRepository->deleteByNumber($entry->getUser(), $entry->getTicket()->getNumber());
    }

    /**
     * @return list<TicketEntry> the latest activity first
     */
    public function findAll(User $user): array
    {
        return $this->entryRepository->findReleased($user);
    }

    /**
     * @return list<TicketEntry> two if a helpdesk ticket and a task share the number
     */
    public function find(User $user, string $digits, ?TicketType $type): array
    {
        return $this->entryRepository->findReleased($user, $digits, $type);
    }

    /**
     * The released ticket with a number as people write it, e.g. "O-8797". The error is the same for a number Odoo does not
     * know, so it tells nothing about tickets that are not released.
     *
     * @throws ApiProblemException if no ticket is released, or two and the type is missing
     */
    public function get(User $user, string $number, ?TicketType $type = null): TicketEntry
    {
        $entries = $this->find($user, $this->toDigits($number), $type);

        return match (\count($entries)) {
            0 => throw new ApiProblemException(Response::HTTP_FORBIDDEN, 'ticket_not_released', \sprintf('The user has not released ticket %s for you.', $number)),
            1 => $entries[0],
            default => throw new ApiProblemException(Response::HTTP_CONFLICT, 'ticket_ambiguous', \sprintf('A helpdesk ticket and a project task with the number %s are released. Name the type.', $number)),
        };
    }

    /**
     * @return string|null null if it is no ticket number
     */
    public function findDigits(string $number): ?string
    {
        return 1 === preg_match('/^(?:[a-z]+-|#)?(\d{1,9})$/i', trim($number), $matches) ? (string) (int) $matches[1] : null;
    }

    /**
     * @throws ApiProblemException if it is no ticket number
     */
    public function toDigits(string $number): string
    {
        return $this->findDigits($number)
            ?? throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'number_invalid', 'This is no ticket number. Write it like "O-8797" or "8797".');
    }
}
