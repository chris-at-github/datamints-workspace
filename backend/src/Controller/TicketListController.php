<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Ticket\TicketEntryChange;
use App\Entity\User;
use App\Enum\TicketType;
use App\Service\Ticket\TicketList;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/tickets', name: 'api_tickets_', requirements: ['id' => OdooRecord::ID_PATTERN])]
final class TicketListController extends AbstractController
{
    public function __construct(
        private readonly TicketList $ticketList,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user, #[MapQueryParameter] bool $archived = false): JsonResponse
    {
        return $this->json($this->ticketList->getView($user, $archived));
    }

    #[Route('/{type}/{id}/entry', name: 'entry_add', methods: ['PUT'])]
    public function add(#[CurrentUser] User $user, TicketType $type, int $id): Response
    {
        $this->ticketList->add($user, $type, $id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/{type}/{id}/entry', name: 'entry_change', methods: ['PATCH'])]
    public function change(#[CurrentUser] User $user, TicketType $type, int $id, #[MapRequestPayload] TicketEntryChange $change): Response
    {
        $this->ticketList->setArchived($user, $type, $id, $change->archived);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/{type}/{id}/entry', name: 'entry_remove', methods: ['DELETE'])]
    public function remove(#[CurrentUser] User $user, TicketType $type, int $id): Response
    {
        $this->ticketList->remove($user, $type, $id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
