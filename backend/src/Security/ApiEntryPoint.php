<?php

declare(strict_types=1);

namespace App\Security;

use App\Exception\ApiProblemException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Answers requests to protected endpoints without a login, also when the session has expired.
 */
final class ApiEntryPoint implements AuthenticationEntryPointInterface
{
    public function start(Request $request, ?AuthenticationException $authException = null): JsonResponse
    {
        return new ApiProblemException(Response::HTTP_UNAUTHORIZED, 'not_authenticated', 'A login is required.')->toResponse();
    }
}
