<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Service\Mcp\McpTokens;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Signs Claude Code in with the personal token of a user.
 */
final readonly class McpTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private McpTokens $tokens,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $user = $this->tokens->findUser($accessToken) ?? throw new BadCredentialsException('The token is unknown.');

        return new UserBadge($user->getUserIdentifier(), static fn (): User => $user);
    }
}
