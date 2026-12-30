<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Ticket\PreparationRequest;
use App\Entity\User;
use App\Service\Ticket\TicketDraftPreparer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/ticket-drafts/{id}/preparation', name: 'api_ticket_draft_preparation_', requirements: ['id' => OdooRecord::ID_PATTERN])]
final class TicketDraftPreparationController extends AbstractController
{
    public function __construct(
        private readonly TicketDraftPreparer $preparer,
    ) {
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(#[CurrentUser] User $user, int $id, #[MapRequestPayload] PreparationRequest $preparation, Request $request): JsonResponse
    {
        $this->releaseSession($request);

        return $this->json($this->preparer->prepare($user, $id, $preparation->instruction));
    }

    #[Route('', name: 'undo', methods: ['DELETE'])]
    public function undo(#[CurrentUser] User $user, int $id, #[MapQueryParameter] bool $discardChanges = false): JsonResponse
    {
        return $this->json($this->preparer->undo($user, $id, $discardChanges));
    }

    /**
     * PHP locks the session for the whole request, so every other request of the user would wait for the AI.
     */
    private function releaseSession(Request $request): void
    {
        $request->getSession()->save();
        // Otherwise the firewall writes the login into the session again at the end, even if the user signed out meanwhile.
        $request->attributes->remove('_security_firewall_run');
    }
}
