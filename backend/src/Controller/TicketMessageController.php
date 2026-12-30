<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Ticket\PostedNoteChange;
use App\Entity\User;
use App\Enum\TicketType;
use App\Service\Ticket\Note\TicketNoteEditor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Own notes that are in Odoo.
 */
#[Route('/api/tickets/{type}/{id}/messages/{message}/text', name: 'api_ticket_message_', requirements: ['id' => OdooRecord::ID_PATTERN, 'message' => OdooRecord::ID_PATTERN])]
final class TicketMessageController extends AbstractController
{
    public function __construct(
        private readonly TicketNoteEditor $editor,
    ) {
    }

    #[Route('', name: 'show', methods: ['GET'])]
    public function show(#[CurrentUser] User $user, TicketType $type, int $id, int $message): JsonResponse
    {
        return $this->json($this->editor->getText($user, $type, $id, $message));
    }

    #[Route('', name: 'change', methods: ['PATCH'])]
    public function change(#[CurrentUser] User $user, TicketType $type, int $id, int $message, #[MapRequestPayload] PostedNoteChange $change): Response
    {
        $this->editor->change($user, $type, $id, $message, $change);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
