<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TicketGroup;
use App\Enum\TicketType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TicketGroup>
 */
final class TicketGroupRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TicketGroup::class);
    }

    public function findByOdooId(TicketType $type, int $odooId): ?TicketGroup
    {
        return $this->findOneBy(['type' => $type, 'odooId' => $odooId]);
    }
}
