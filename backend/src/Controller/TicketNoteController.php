<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Ticket\NotePostingRequest;
use App\Dto\Ticket\NoteSuggestionRequest;
use App\Dto\Ticket\TicketNoteRequest;
use App\Entity\User;
use App\Enum\StageProblem;
use App\Enum\TicketType;
use App\Security\SessionReleaser;
use App\Service\Ticket\File\TicketFiles;
use App\Service\Ticket\Note\TicketNoteAssistant;
use App\Service\Ticket\Note\TicketNotePoster;
use App\Service\Ticket\Note\TicketNotes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Own notes until they are in Odoo, and wording notes with the AI.
 */
#[Route('/api', name: 'api_ticket_note_', requirements: ['id' => OdooRecord::ID_PATTERN, 'note' => OdooRecord::ID_PATTERN])]
final class TicketNoteController extends AbstractController
{
    public function __construct(
        private readonly TicketNotes $notes,
        private readonly TicketNotePoster $poster,
        private readonly TicketFiles $files,
        private readonly TicketNoteAssistant $assistant,
        private readonly SessionReleaser $sessionReleaser,
    ) {
    }

    #[Route('/tickets/{type}/{id}/notes', name: 'list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user, TicketType $type, int $id): JsonResponse
    {
        return $this->json($this->notes->findOfTicket($user, $type, $id));
    }

    #[Route('/tickets/{type}/{id}/notes', name: 'create', methods: ['POST'])]
    public function create(#[CurrentUser] User $user, TicketType $type, int $id, #[MapRequestPayload] TicketNoteRequest $request): JsonResponse
    {
        return $this->json(['id' => $this->notes->create($user, $type, $id, $request->text)], Response::HTTP_CREATED);
    }

    /**
     * Also for a note that is in Odoo, the text comes from the browser.
     */
    #[Route('/tickets/{type}/{id}/notes/suggestion', name: 'suggest', methods: ['POST'])]
    public function suggest(#[CurrentUser] User $user, TicketType $type, int $id, #[MapRequestPayload] NoteSuggestionRequest $suggestion, Request $request): JsonResponse
    {
        // The AI needs several seconds.
        $this->sessionReleaser->release($request);

        return $this->json($this->assistant->suggest($user, $type, $id, $suggestion));
    }

    #[Route('/ticket-notes/{note}', name: 'change', methods: ['PUT'])]
    public function change(#[CurrentUser] User $user, int $note, #[MapRequestPayload] TicketNoteRequest $request): Response
    {
        $this->notes->changeText($user, $note, $request->text);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/ticket-notes/{note}/files', name: 'add_file', methods: ['POST'])]
    public function addFile(#[CurrentUser] User $user, int $note, #[MapUploadedFile] ?UploadedFile $file): JsonResponse
    {
        return $this->json($this->files->addToNote($user, $note, $file), Response::HTTP_CREATED);
    }

    /**
     * With content only if the note is posted, but the stage of the ticket could not be changed.
     */
    #[Route('/ticket-notes/{note}/posting', name: 'post', methods: ['POST'])]
    public function post(#[CurrentUser] User $user, int $note, #[MapRequestPayload] ?NotePostingRequest $request = null): Response
    {
        $problem = $this->poster->post($user, $note, $request?->stage);

        return $problem instanceof StageProblem ? $this->json(['stageProblem' => $problem]) : new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/ticket-notes/{note}', name: 'discard', methods: ['DELETE'])]
    public function discard(#[CurrentUser] User $user, int $note): Response
    {
        $this->notes->discard($user, $note);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
