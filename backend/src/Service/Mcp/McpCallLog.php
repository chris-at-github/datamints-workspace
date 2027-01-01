<?php

declare(strict_types=1);

namespace App\Service\Mcp;

use App\Dto\Ticket\McpCallDetails;
use App\Entity\McpCall;
use App\Entity\Ticket;
use App\Entity\TicketDraft;
use App\Entity\User;
use App\Enum\TicketType;
use App\Repository\McpCallRepository;
use App\Repository\TicketRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The calls of Claude, so users can see what it did with their tickets. They are kept for 90 days.
 */
final readonly class McpCallLog
{
    private const int LIMIT = 50;

    public function __construct(
        private McpCallRepository $callRepository,
        private TicketRepository $ticketRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * There is no scheduler, so this also deletes the old calls.
     */
    public function add(McpCall $call): void
    {
        $this->callRepository->deleteExpired($this->clock->now());
        $this->entityManager->persist($call);
        $this->entityManager->flush();
    }

    /**
     * @return list<McpCallDetails> the latest first
     */
    public function getOfTicket(User $user, TicketType $type, int $odooId): array
    {
        $this->callRepository->deleteExpired($this->clock->now());
        $ticket = $this->ticketRepository->findByOdooId($type, $odooId);
        // The number of a task is its id, the one of a helpdesk ticket is only known if the ticket was in a list before.
        $number = $ticket instanceof Ticket ? $ticket->getNumber() : (TicketType::Project === $type ? (string) $odooId : '');

        return array_map(McpCallDetails::fromCall(...), $this->callRepository->findOfTicket($user, $type, $odooId, $number, self::LIMIT));
    }

    /**
     * @return list<McpCallDetails> the latest first
     */
    public function getOfDraft(TicketDraft $draft): array
    {
        $this->callRepository->deleteExpired($this->clock->now());

        return array_map(McpCallDetails::fromCall(...), $this->callRepository->findOfDraft($draft, self::LIMIT));
    }
}
