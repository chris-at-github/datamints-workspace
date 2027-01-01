<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\FileUpload;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FileUpload>
 */
final class FileUploadRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FileUpload::class);
    }

    /**
     * Reads the upload again and locks it until the end of the transaction.
     */
    public function lockByHash(string $tokenHash): ?FileUpload
    {
        return $this->lock($this->createQueryBuilder('upload')
            ->where('upload.tokenHash = :hash')
            ->setParameter('hash', $tokenHash))[0] ?? null;
    }

    /**
     * Reads the uploads again and locks them until the end of the transaction.
     *
     * @param list<int> $ids
     *
     * @return list<FileUpload>
     */
    public function lockOfUser(User $user, array $ids): array
    {
        return $this->lock($this->createQueryBuilder('upload')
            ->where('upload.user = :user AND upload.id IN (:ids)')
            ->setParameter('user', $user)
            ->setParameter('ids', $ids));
    }

    /**
     * Addresses nobody used in time, and files that were not needed in time.
     *
     * @return list<FileUpload>
     */
    public function lockExpired(\DateTimeImmutable $now): array
    {
        return $this->lock($this->createQueryBuilder('upload')
            ->where('upload.usedAt IS NULL AND upload.createdAt < :created')
            ->orWhere('upload.usedAt < :used')
            ->setParameter('created', $now->modify('-'.FileUpload::LIFETIME))
            ->setParameter('used', $now->modify('-'.FileUpload::FILE_LIFETIME)));
    }

    public function deleteUnused(User $user): void
    {
        $this->createQueryBuilder('upload')
            ->delete()
            ->where('upload.user = :user AND upload.usedAt IS NULL')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }

    /**
     * @return list<FileUpload>
     */
    private function lock(QueryBuilder $query): array
    {
        return array_values($query
            ->orderBy('upload.id', \SortDirection::Ascending)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult());
    }
}
