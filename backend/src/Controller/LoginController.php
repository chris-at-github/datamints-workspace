<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\LoginRequest;
use App\Security\OdooLoginAuthenticator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class LoginController extends AbstractController
{
    /**
     * Provides the route and its documentation, the request is answered by the authenticator.
     *
     * @see OdooLoginAuthenticator
     */
    #[Route('/api/login', name: 'api_login', methods: ['POST'])]
    public function __invoke(#[MapRequestPayload] LoginRequest $login): JsonResponse
    {
        throw new \LogicException('The login is handled by the OdooLoginAuthenticator.');
    }
}
