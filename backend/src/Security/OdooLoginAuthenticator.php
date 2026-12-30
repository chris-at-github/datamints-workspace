<?php

declare(strict_types=1);

namespace App\Security;

use App\Dto\LoginRequest;
use App\Dto\UserProfile;
use App\Entity\User;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Odoo\OdooPasswordChecker;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Handles POST /api/login: Odoo checks the password, Symfony keeps the user in the session.
 */
final class OdooLoginAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly OdooPasswordChecker $passwordChecker,
        private readonly OdooAccount $odooAccount,
        private readonly OdooConfiguration $configuration,
        private readonly SerializerInterface $serializer,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function supports(Request $request): bool
    {
        return 'api_login' === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        $login = $this->readLogin($request);

        // Odoo is only asked when Symfony loads the user, which is after the check for too many attempts.
        return new SelfValidatingPassport(new UserBadge($login->username, function () use ($login): User {
            try {
                return $this->odooAccount->saveUser($this->passwordChecker->check($login->username, $login->password));
            } catch (OdooException $exception) {
                throw new AuthenticationException('Odoo did not accept the login.', previous: $exception);
            }
        }));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): JsonResponse
    {
        $user = $token->getUser();
        \assert($user instanceof User);

        return JsonResponse::fromJsonString($this->serializer->serialize(UserProfile::fromUser($user, $this->configuration->isWritingEnabled), 'json'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        $previous = $exception->getPrevious();

        $problem = match (true) {
            $exception instanceof TooManyLoginAttemptsAuthenticationException => new ApiProblemException(Response::HTTP_TOO_MANY_REQUESTS, 'too_many_attempts', 'Too many failed logins, try again in a minute.'),
            $previous instanceof OdooException => ApiProblemException::fromOdoo($previous),
            default => new ApiProblemException(Response::HTTP_UNAUTHORIZED, 'invalid_credentials', 'The user name or the password is wrong.'),
        };

        if ($problem->getStatusCode() >= 500) {
            $this->logger->error('The login could not be checked with Odoo.', ['exception' => $previous]);
        }

        return $problem->toResponse();
    }

    private function readLogin(Request $request): LoginRequest
    {
        if ('json' !== $request->getContentTypeFormat()) {
            throw new UnsupportedMediaTypeHttpException('The login must be sent as JSON.');
        }

        try {
            $login = $this->serializer->deserialize($request->getContent(), LoginRequest::class, 'json');
        } catch (ExceptionInterface) {
            // Dropped on purpose, because the exception could contain the password.
            $login = null;
        }

        if (null === $login || '' === $login->username || '' === $login->password) {
            throw new BadRequestHttpException('The login needs a username and a password.');
        }

        return $login;
    }
}
