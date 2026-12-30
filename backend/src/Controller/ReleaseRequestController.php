<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Dto\Ticket\ReleaseChoice;
use App\Entity\User;
use App\EventListener\SessionIdleListener;
use App\Security\SessionReleaser;
use App\Service\Ticket\ReleaseRequests;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/release-requests', name: 'api_release_requests_', requirements: ['id' => OdooRecord::ID_PATTERN])]
final class ReleaseRequestController extends AbstractController
{
    public function __construct(
        private readonly ReleaseRequests $requests,
        private readonly SessionReleaser $sessionReleaser,
    ) {
    }

    // Every open page asks every few seconds.
    #[Route('', name: 'list', defaults: [SessionIdleListener::IGNORED => true], methods: ['GET'])]
    public function list(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $this->sessionReleaser->release($request);

        return $this->json($this->requests->findOpen($user));
    }

    #[Route('/{id}/release', name: 'release', methods: ['POST'])]
    public function release(#[CurrentUser] User $user, int $id, #[MapRequestPayload] ReleaseChoice $choice): Response
    {
        $this->requests->release($user, $id, $choice->type, $choice->id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}/rejection', name: 'reject', methods: ['POST'])]
    public function reject(#[CurrentUser] User $user, int $id): Response
    {
        $this->requests->reject($user, $id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
