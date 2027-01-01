<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Entity\User;
use App\Enum\TicketType;
use App\Service\Mcp\McpCallLog;
use App\Service\Ticket\TicketDrafts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class McpCallController extends AbstractController
{
    public function __construct(
        private readonly McpCallLog $log,
        private readonly TicketDrafts $drafts,
    ) {
    }

    #[Route('/api/tickets/{type}/{id}/mcp-calls', name: 'api_ticket_mcp_calls', requirements: ['id' => OdooRecord::ID_PATTERN], methods: ['GET'])]
    public function list(#[CurrentUser] User $user, TicketType $type, int $id): JsonResponse
    {
        return $this->json($this->log->getOfTicket($user, $type, $id));
    }

    #[Route('/api/ticket-drafts/{id}/mcp-calls', name: 'api_ticket_draft_mcp_calls', requirements: ['id' => OdooRecord::ID_PATTERN], methods: ['GET'])]
    public function listOfDraft(#[CurrentUser] User $user, int $id): JsonResponse
    {
        return $this->json($this->log->getOfDraft($this->drafts->get($user, $id)));
    }
}
