<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Entity\User;
use App\Enum\TicketType;
use App\Service\Ticket\File\TicketFiles;
use App\Service\Ticket\File\TicketFileTransfer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api', name: 'api_ticket_file_', requirements: ['id' => OdooRecord::ID_PATTERN])]
final class TicketFileController extends AbstractController
{
    public function __construct(
        private readonly TicketFiles $files,
        private readonly TicketFileTransfer $transfer,
    ) {
    }

    #[Route('/ticket-drafts/{id}/files', name: 'add_to_draft', methods: ['POST'])]
    public function addToDraft(#[CurrentUser] User $user, int $id, #[MapUploadedFile] ?UploadedFile $file): JsonResponse
    {
        return $this->json($this->files->addToDraft($user, $id, $file), Response::HTTP_CREATED);
    }

    #[Route('/tickets/{type}/{id}/files', name: 'list', methods: ['GET'])]
    public function list(#[CurrentUser] User $user, TicketType $type, int $id): JsonResponse
    {
        return $this->json($this->files->findOfTicket($user, $type, $id));
    }

    #[Route('/tickets/{type}/{id}/files', name: 'add_to_ticket', methods: ['POST'])]
    public function addToTicket(#[CurrentUser] User $user, TicketType $type, int $id, #[MapUploadedFile] ?UploadedFile $file): JsonResponse
    {
        return $this->json($this->files->addToTicket($user, $type, $id, $file), Response::HTTP_CREATED);
    }

    #[Route('/tickets/{type}/{id}/files/transfer', name: 'transfer', methods: ['POST'])]
    public function transfer(#[CurrentUser] User $user, TicketType $type, int $id): JsonResponse
    {
        return $this->json($this->transfer->transfer($user, $type, $id));
    }

    #[Route('/ticket-files/{id}', name: 'remove', methods: ['DELETE'])]
    public function remove(#[CurrentUser] User $user, int $id): Response
    {
        $this->files->remove($user, $id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
