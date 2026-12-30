<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\McpToken;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<McpToken>
 */
final class McpTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, McpToken::class);
    }

    public function findOneOfUser(User $user): ?McpToken
    {
        return $this->findOneBy(['user' => $user]);
    }

    public function findOneByHash(string $hash): ?McpToken
    {
        return $this->findOneBy(['hash' => $hash]);
    }
}
