<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Entity\User;
use App\Enum\TicketDescriptionField;
use App\Enum\TicketType;
use App\Service\Ticket\TicketList;
use App\Service\Ticket\TicketViewer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/tickets/{type}/{id}', name: 'api_ticket_', requirements: ['id' => OdooRecord::ID_PATTERN], methods: ['GET'])]
final class TicketController extends AbstractController
{
    public function __construct(
        private readonly TicketViewer $viewer,
        private readonly TicketList $ticketList,
    ) {
    }

    #[Route('', name: 'show')]
    public function show(#[CurrentUser] User $user, TicketType $type, int $id): JsonResponse
    {
        $details = $this->viewer->getDetails($user, $type, $id);
        $this->ticketList->recordVisit($user, $type, $id);

        return $this->json($details);
    }

    #[Route('/descriptions/{field}', name: 'description')]
    public function description(#[CurrentUser] User $user, TicketType $type, int $id, TicketDescriptionField $field): JsonResponse
    {
        return $this->json($this->viewer->getDescription($user, $type, $id, $field));
    }

    #[Route('/conversation', name: 'conversation')]
    public function conversation(#[CurrentUser] User $user, TicketType $type, int $id): JsonResponse
    {
        return $this->json($this->viewer->getConversation($user, $type, $id));
    }
}
