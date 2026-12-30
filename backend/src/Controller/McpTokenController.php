<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\McpTokenDetails;
use App\Entity\User;
use App\Service\Mcp\McpTokens;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/me/mcp-token', name: 'api_me_mcp_token_')]
final class McpTokenController extends AbstractController
{
    public function __construct(
        private readonly McpTokens $tokens,
    ) {
    }

    #[Route('', name: 'show', methods: ['GET'])]
    public function show(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(McpTokenDetails::fromToken($this->tokens->find($user)));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($this->tokens->create($user), Response::HTTP_CREATED);
    }

    #[Route('', name: 'revoke', methods: ['DELETE'])]
    public function revoke(#[CurrentUser] User $user): Response
    {
        $this->tokens->revoke($user);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
