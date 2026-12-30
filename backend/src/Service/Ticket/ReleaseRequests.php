<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Ticket\ReleaseAnswer;
use App\Dto\Ticket\ReleaseRequestDetails;
use App\Dto\Ticket\TicketReference;
use App\Entity\ReleaseRequest;
use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\ReleaseStatus;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Repository\ReleaseRequestRepository;
use App\Service\Odoo\OdooAccount;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Claude asks for a ticket, the user decides in the list. A request expires after 24 hours.
 */
final readonly class ReleaseRequests
{
    public function __construct(
        private TicketReleases $releases,
        private TicketList $ticketList,
        private OdooAccount $odooAccount,
        private OdooTicketReader $ticketReader,
        private ReleaseRequestRepository $requestRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Only asks Odoo for a number that is neither released nor requested yet.
     *
     * @param string $number as people write it, e.g. "O-8797"
     *
     * @throws ApiProblemException if it is no number, or the user has no such ticket in Odoo
     * @throws OdooException
     */
    public function ask(User $user, string $number, ?TicketType $type): ReleaseAnswer
    {
        $digits = $this->releases->toDigits($number);
        $released = $this->releases->find($user, $digits, $type);

        if ([] !== $released) {
            return new ReleaseAnswer(ReleaseStatus::Released, array_map(static fn (TicketEntry $entry): TicketReference => TicketReference::fromTicket($entry->getTicket()), $released));
        }

        $this->requestRepository->deleteExpired($this->clock->now());
        $request = $this->requestRepository->findOneByNumber($user, $digits);

        if ($request instanceof ReleaseRequest && $request->isRejected()) {
            return new ReleaseAnswer(ReleaseStatus::Rejected, $this->filter($request->getCandidates(), $type));
        }

        $candidates = $request instanceof ReleaseRequest ? $this->filter($request->getCandidates(), $type) : [];

        if ([] === $candidates) {
            // An open request for the other type now offers both.
            $candidates = $this->findInOdoo($user, $digits, $request instanceof ReleaseRequest ? null : $type);

            if ([] === $this->filter($candidates, $type)) {
                throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'ticket_not_found', \sprintf('Odoo has no ticket %s, or the user may not read it.', $number));
            }

            if ($request instanceof ReleaseRequest) {
                $request->setCandidates($candidates);
            } else {
                $this->entityManager->persist(new ReleaseRequest($user, $digits, $candidates, $this->clock->now()));
            }

            $this->entityManager->flush();
        }

        return new ReleaseAnswer(ReleaseStatus::Pending, $this->filter($candidates, $type));
    }

    /**
     * @return list<ReleaseRequestDetails> the latest first
     */
    public function findOpen(User $user): array
    {
        return array_map(ReleaseRequestDetails::fromRequest(...), $this->requestRepository->findOpen($user, $this->clock->now()));
    }

    /**
     * Adds the ticket to the list, or restores it. This ends the request.
     *
     * @throws ApiProblemException if there is no such request, or it is about another ticket
     * @throws OdooException
     */
    public function release(User $user, int $id, TicketType $type, int $odooId): void
    {
        $isOffered = array_any($this->getOpen($user, $id)->getCandidates(), static fn (TicketReference $ticket): bool => $ticket->type === $type && $ticket->id === $odooId);

        if (!$isOffered) {
            throw $this->createNotFound();
        }

        $this->ticketList->add($user, $type, $odooId, true);
    }

    /**
     * @throws ApiProblemException if there is no such request
     */
    public function reject(User $user, int $id): void
    {
        $this->getOpen($user, $id)->reject($this->clock->now());
        $this->entityManager->flush();
    }

    /**
     * @return list<TicketReference>
     *
     * @throws OdooException
     */
    private function findInOdoo(User $user, string $digits, ?TicketType $type): array
    {
        $tickets = $this->ticketReader->findByNumber($this->odooAccount->createClient($user), (int) $digits);

        return $this->filter(array_map(TicketReference::fromOdoo(...), $tickets), $type);
    }

    /**
     * @param list<TicketReference> $tickets
     *
     * @return list<TicketReference>
     */
    private function filter(array $tickets, ?TicketType $type): array
    {
        return array_values(array_filter($tickets, static fn (TicketReference $ticket): bool => !$type instanceof TicketType || $ticket->type === $type));
    }

    private function getOpen(User $user, int $id): ReleaseRequest
    {
        return $this->requestRepository->findOneOpen($user, $id, $this->clock->now()) ?? throw $this->createNotFound();
    }

    private function createNotFound(): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_NOT_FOUND, 'release_request_not_found', 'The request has expired or was already answered.');
    }
}
