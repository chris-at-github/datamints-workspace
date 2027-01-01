<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Ticket\CustomerMessageChange;
use App\Dto\Ticket\CustomerMessageRequest;
use App\Dto\Ticket\MarkdownPreviewRequest;
use App\Dto\Ticket\MessageSendingRequest;
use App\Dto\Ticket\MessageSuggestionRequest;
use App\Entity\User;
use App\Enum\TicketType;
use App\Security\SessionReleaser;
use App\Service\Ticket\File\TicketFiles;
use App\Service\Ticket\Message\CustomerMessageAssistant;
use App\Service\Ticket\Message\CustomerMessages;
use App\Service\Ticket\Message\CustomerMessageSender;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Own messages to customers: preparing them, and sending them after the confirmation of the user.
 */
#[Route('/api', name: 'api_customer_message_', requirements: ['id' => OdooRecord::ID_PATTERN, 'message' => OdooRecord::ID_PATTERN])]
final class CustomerMessageController extends AbstractController
{
    public function __construct(
        private readonly CustomerMessages $messages,
        private readonly CustomerMessageSender $sender,
        private readonly CustomerMessageAssistant $assistant,
        private readonly TicketFiles $files,
        private readonly SessionReleaser $sessionReleaser,
    ) {
    }

    /**
     * Null if the ticket has no message that is not sent.
     */
    #[Route('/tickets/{type}/{id}/customer-message', name: 'show', methods: ['GET'])]
    public function show(#[CurrentUser] User $user, TicketType $type, int $id): JsonResponse
    {
        return $this->json(['message' => $this->messages->findOfTicket($user, $type, $id)]);
    }

    #[Route('/tickets/{type}/{id}/customer-message', name: 'create', methods: ['POST'])]
    public function create(#[CurrentUser] User $user, TicketType $type, int $id, #[MapRequestPayload] CustomerMessageRequest $request): JsonResponse
    {
        return $this->json($this->messages->create($user, $type, $id, $request), Response::HTTP_CREATED);
    }

    #[Route('/tickets/{type}/{id}/customer-message/suggestion', name: 'suggest', methods: ['POST'])]
    public function suggest(#[CurrentUser] User $user, TicketType $type, int $id, #[MapRequestPayload] MessageSuggestionRequest $suggestion, Request $request): JsonResponse
    {
        // The AI needs several seconds.
        $this->sessionReleaser->release($request);

        return $this->json($this->assistant->suggest($user, $type, $id, $suggestion));
    }

    /**
     * Also names formatting a message cannot have.
     */
    #[Route('/customer-messages/preview', name: 'preview', methods: ['POST'])]
    public function preview(#[MapRequestPayload] MarkdownPreviewRequest $request): JsonResponse
    {
        return $this->json($this->messages->preview($request->markdown));
    }

    #[Route('/customer-messages/{message}', name: 'change', methods: ['PUT'])]
    public function change(#[CurrentUser] User $user, int $message, #[MapRequestPayload] CustomerMessageChange $change): JsonResponse
    {
        return $this->json($this->messages->change($user, $message, $change));
    }

    #[Route('/customer-messages/{message}', name: 'discard', methods: ['DELETE'])]
    public function discard(#[CurrentUser] User $user, int $message, #[MapQueryParameter] int $version): Response
    {
        $this->messages->discard($user, $message, $version);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/customer-messages/{message}/assistant-change', name: 'undo', methods: ['DELETE'])]
    public function undoAssistantChange(#[CurrentUser] User $user, int $message, #[MapQueryParameter] int $version, #[MapQueryParameter] bool $discardChanges = false): JsonResponse
    {
        return $this->json($this->messages->undoAssistantChange($user, $message, $version, $discardChanges));
    }

    #[Route('/customer-messages/{message}/files', name: 'add_file', methods: ['POST'])]
    public function addFile(#[CurrentUser] User $user, int $message, #[MapUploadedFile] ?UploadedFile $file): JsonResponse
    {
        return $this->json($this->files->addToCustomerMessage($user, $message, $file), Response::HTTP_CREATED);
    }

    /**
     * What the user confirms.
     */
    #[Route('/customer-messages/{message}/sending', name: 'sending', methods: ['GET'])]
    public function getSending(#[CurrentUser] User $user, int $message): JsonResponse
    {
        return $this->json($this->sender->getSending($user, $message));
    }

    #[Route('/customer-messages/{message}/sending', name: 'send', methods: ['POST'])]
    public function send(#[CurrentUser] User $user, int $message, #[MapRequestPayload] MessageSendingRequest $request): JsonResponse
    {
        return $this->json($this->sender->send($user, $message, $request));
    }

    #[Route('/customer-messages/{message}/check', name: 'check', methods: ['POST'])]
    public function check(#[CurrentUser] User $user, int $message): JsonResponse
    {
        return $this->json($this->sender->check($user, $message));
    }
}
