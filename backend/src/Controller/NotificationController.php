<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\EventListener\SessionIdleListener;
use App\Security\SessionReleaser;
use App\Service\Ticket\NotificationReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class NotificationController extends AbstractController
{
    public function __construct(
        private readonly NotificationReader $reader,
        private readonly SessionReleaser $sessionReleaser,
    ) {
    }

    // Every open page asks every few seconds.
    #[Route('/api/notifications', name: 'api_notifications', defaults: [SessionIdleListener::IGNORED => true], methods: ['GET'])]
    public function list(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $this->sessionReleaser->release($request);

        return $this->json($this->reader->read($user));
    }
}
