<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Ticket\DraftMatchRequest;
use App\Dto\Ticket\DraftVersionRequest;
use App\Dto\Ticket\MarkdownPreviewRequest;
use App\Dto\Ticket\TicketDraftChange;
use App\Dto\Ticket\TicketDraftRequest;
use App\Entity\User;
use App\Service\Ticket\TicketCreator;
use App\Service\Ticket\TicketDrafts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/ticket-drafts', name: 'api_ticket_draft_', requirements: ['id' => OdooRecord::ID_PATTERN])]
final class TicketDraftController extends AbstractController
{
    public function __construct(
        private readonly TicketDrafts $drafts,
        private readonly TicketCreator $creator,
    ) {
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(#[CurrentUser] User $user, #[MapRequestPayload] TicketDraftRequest $request): JsonResponse
    {
        return $this->json($this->drafts->create($user, $request), Response::HTTP_CREATED);
    }

    #[Route('/preview', name: 'preview', methods: ['POST'])]
    public function preview(#[MapRequestPayload] MarkdownPreviewRequest $request): JsonResponse
    {
        return $this->json($this->drafts->preview($request->markdown));
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(#[CurrentUser] User $user, int $id): JsonResponse
    {
        return $this->json($this->drafts->getDetails($user, $id));
    }

    #[Route('/{id}', name: 'change', methods: ['PATCH'])]
    public function change(#[CurrentUser] User $user, int $id, #[MapRequestPayload] TicketDraftChange $change): JsonResponse
    {
        return $this->json($this->drafts->change($user, $id, $change));
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(#[CurrentUser] User $user, int $id): Response
    {
        $this->drafts->delete($user, $id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}/ticket', name: 'ticket_create', methods: ['POST'])]
    public function createTicket(#[CurrentUser] User $user, int $id, #[MapRequestPayload] DraftVersionRequest $request): JsonResponse
    {
        return $this->json($this->creator->create($user, $id, $request->version));
    }

    #[Route('/{id}/matches', name: 'matches', methods: ['GET'])]
    public function matches(#[CurrentUser] User $user, int $id): JsonResponse
    {
        return $this->json($this->creator->findMatches($user, $id));
    }

    #[Route('/{id}/ticket', name: 'ticket_link', methods: ['PUT'])]
    public function linkTicket(#[CurrentUser] User $user, int $id, #[MapRequestPayload] DraftMatchRequest $request): JsonResponse
    {
        return $this->json($this->creator->link($user, $id, $request->id));
    }

    #[Route('/{id}/lock', name: 'reopen', methods: ['DELETE'])]
    public function reopen(#[CurrentUser] User $user, int $id): Response
    {
        $this->creator->reopen($user, $id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
