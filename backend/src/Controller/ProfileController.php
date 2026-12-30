<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\OdooKeyRequest;
use App\Dto\UserProfile;
use App\Entity\User;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooConfiguration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ProfileController extends AbstractController
{
    public function __construct(
        private readonly OdooConfiguration $configuration,
    ) {
    }

    #[Route('/api/me', name: 'api_me', methods: ['GET'])]
    public function show(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(UserProfile::fromUser($user, $this->configuration->isWritingEnabled));
    }

    #[Route('/api/me/odoo-key', name: 'api_me_odoo_key', methods: ['PUT'])]
    public function storeOdooKey(#[CurrentUser] User $user, #[MapRequestPayload] OdooKeyRequest $payload, OdooAccount $odooAccount): JsonResponse
    {
        $odooAccount->storeKey($user, $payload->apiKey);

        return $this->json(UserProfile::fromUser($user, $this->configuration->isWritingEnabled));
    }
}
