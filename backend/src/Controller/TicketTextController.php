<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Ticket\RestorationRequest;
use App\Dto\Ticket\SuggestionRequest;
use App\Dto\Ticket\TicketTextsChange;
use App\Entity\User;
use App\Enum\TicketType;
use App\Security\SessionReleaser;
use App\Service\Ticket\TicketEditor;
use App\Service\Ticket\TicketTextAssistant;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/tickets/{type}/{id}', name: 'api_ticket_text_', requirements: ['id' => OdooRecord::ID_PATTERN, 'revision' => OdooRecord::ID_PATTERN])]
final class TicketTextController extends AbstractController
{
    public function __construct(
        private readonly TicketEditor $editor,
        private readonly TicketTextAssistant $assistant,
        private readonly SessionReleaser $sessionReleaser,
    ) {
    }

    #[Route('/texts', name: 'show', methods: ['GET'])]
    public function show(#[CurrentUser] User $user, TicketType $type, int $id): JsonResponse
    {
        return $this->json($this->editor->getTexts($user, $type, $id));
    }

    #[Route('/texts', name: 'change', methods: ['PATCH'])]
    public function change(#[CurrentUser] User $user, TicketType $type, int $id, #[MapRequestPayload] TicketTextsChange $change): Response
    {
        $this->editor->change($user, $type, $id, $change);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/suggestion', name: 'suggest', methods: ['POST'])]
    public function suggest(#[CurrentUser] User $user, TicketType $type, int $id, #[MapRequestPayload] SuggestionRequest $suggestion, Request $request): JsonResponse
    {
        // The AI needs several seconds.
        $this->sessionReleaser->release($request);

        return $this->json($this->assistant->suggest($user, $type, $id, $suggestion));
    }

    #[Route('/revisions', name: 'revisions', methods: ['GET'])]
    public function revisions(#[CurrentUser] User $user, TicketType $type, int $id): JsonResponse
    {
        return $this->json($this->editor->getRevisions($user, $type, $id));
    }

    #[Route('/revisions/{revision}/restoration', name: 'restore', methods: ['POST'])]
    public function restore(#[CurrentUser] User $user, TicketType $type, int $id, int $revision, #[MapRequestPayload] RestorationRequest $request): Response
    {
        $this->editor->restore($user, $type, $id, $revision, $request);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
