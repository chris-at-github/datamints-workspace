<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooRecord;
use App\Entity\User;
use App\Enum\TicketType;
use App\Service\Ticket\TicketFinder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/ticket-finder', name: 'api_ticket_finder_', requirements: ['id' => OdooRecord::ID_PATTERN, 'number' => OdooRecord::ID_PATTERN])]
final class TicketFinderController extends AbstractController
{
    public function __construct(
        private readonly TicketFinder $finder,
    ) {
    }

    #[Route('/favorites', name: 'favorites', methods: ['GET'])]
    public function favorites(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->finder->getFavorites($user));
    }

    #[Route('/favorites/{type}/{id}', name: 'favorite_add', methods: ['PUT'])]
    public function addFavorite(#[CurrentUser] User $user, TicketType $type, int $id): Response
    {
        $this->finder->addFavorite($user, $type, $id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/favorites/{type}/{id}', name: 'favorite_remove', methods: ['DELETE'])]
    public function removeFavorite(#[CurrentUser] User $user, TicketType $type, int $id): Response
    {
        $this->finder->removeFavorite($user, $type, $id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/recently-worked', name: 'recently_worked', methods: ['GET'])]
    public function recentlyWorked(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->finder->findRecentlyWorked($user));
    }

    #[Route('/number/{number}', name: 'number', methods: ['GET'])]
    public function number(#[CurrentUser] User $user, int $number): JsonResponse
    {
        return $this->json($this->finder->findByNumber($user, $number));
    }

    #[Route('/groups/{type}', name: 'groups', methods: ['GET'])]
    public function groups(#[CurrentUser] User $user, TicketType $type): JsonResponse
    {
        return $this->json($this->finder->getGroups($user, $type));
    }

    #[Route('/groups/{type}/search', name: 'group_search', methods: ['GET'])]
    public function searchGroups(
        #[CurrentUser] User $user,
        TicketType $type,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_REGEXP, options: ['regexp' => '/\A.{2,100}\z/u'], validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] string $query,
    ): JsonResponse {
        return $this->json($this->finder->searchGroups($user, $type, $query));
    }

    #[Route('/groups/{type}/{id}/tickets', name: 'group_tickets', methods: ['GET'])]
    public function groupTickets(#[CurrentUser] User $user, TicketType $type, int $id, #[MapQueryParameter] bool $onlyAssigned = true): JsonResponse
    {
        return $this->json($this->finder->openGroup($user, $type, $id, $onlyAssigned));
    }

    #[Route('/groups/{type}/{id}/pin', name: 'group_pin', methods: ['PUT'])]
    public function pinGroup(#[CurrentUser] User $user, TicketType $type, int $id): Response
    {
        $this->finder->pinGroup($user, $type, $id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/groups/{type}/{id}/pin', name: 'group_unpin', methods: ['DELETE'])]
    public function unpinGroup(#[CurrentUser] User $user, TicketType $type, int $id): Response
    {
        $this->finder->unpinGroup($user, $type, $id);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
