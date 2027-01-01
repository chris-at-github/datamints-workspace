<?php

declare(strict_types=1);

namespace App\Service\Mcp;

use App\Dto\NewMcpToken;
use App\Entity\McpToken;
use App\Entity\User;
use App\Repository\FileUploadRepository;
use App\Repository\McpTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The personal token of a user for Claude Code. A new one replaces the old one. Open upload addresses end with it.
 */
final readonly class McpTokens
{
    // Makes a token recognizable, e.g. for tools that search for leaked secrets.
    private const string PREFIX = 'dmw_';

    public function __construct(
        private McpTokenRepository $tokenRepository,
        private FileUploadRepository $uploadRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        #[Autowire(env: 'MCP_SERVER_NAME')]
        private string $serverName,
        #[Autowire(env: 'FRONTEND_URL')]
        private string $frontendUrl,
        #[Autowire(param: 'kernel.environment')]
        private string $environment,
    ) {
    }

    public function find(User $user): ?McpToken
    {
        return $this->tokenRepository->findOneOfUser($user);
    }

    public function create(User $user): NewMcpToken
    {
        $token = self::PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $existing = $this->find($user);
        $this->uploadRepository->deleteUnused($user);

        if ($existing instanceof McpToken) {
            $existing->replace($this->hash($token), $this->clock->now());
        } else {
            $this->entityManager->persist(new McpToken($user, $this->hash($token), $this->clock->now()));
        }

        $this->entityManager->flush();

        return new NewMcpToken($token, $this->createCommand($token, $existing instanceof McpToken));
    }

    public function revoke(User $user): void
    {
        $token = $this->find($user);
        $this->uploadRepository->deleteUnused($user);

        if ($token instanceof McpToken) {
            $this->entityManager->remove($token);
            $this->entityManager->flush();
        }
    }

    /**
     * Finds the user of a token and remembers its use.
     */
    public function findUser(#[\SensitiveParameter] string $token): ?User
    {
        $found = $this->tokenRepository->findOneByHash($this->hash($token));

        if ($found?->recordUse($this->clock->now()) ?? false) {
            $this->entityManager->flush();
        }

        return $found?->getUser();
    }

    private function createCommand(#[\SensitiveParameter] string $token, bool $isReplacement): string
    {
        // The development is only needed inside its own project.
        $scope = 'prod' === $this->environment ? 'user' : 'local';
        $command = \sprintf('claude mcp add --transport http --scope %s %s %s/api/mcp --header "Authorization: Bearer %s"', $scope, $this->serverName, rtrim($this->frontendUrl, '/'), $token);

        // Claude Code does not replace a server by itself.
        return $isReplacement ? \sprintf('claude mcp remove --scope %s %s; %s', $scope, $this->serverName, $command) : $command;
    }

    /**
     * A fast hash is enough, the token is a long random value nobody can guess.
     */
    private function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
