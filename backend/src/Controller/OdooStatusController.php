<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Odoo\OdooConnection;
use App\Entity\User;
use App\Service\Odoo\OdooAccount;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class OdooStatusController extends AbstractController
{
    #[Route('/api/odoo/status', name: 'api_odoo_status', methods: ['GET'])]
    public function __invoke(#[CurrentUser] User $user, OdooAccount $odooAccount): JsonResponse
    {
        return $this->json(new OdooConnection($odooAccount->checkConnection($user)));
    }
}
