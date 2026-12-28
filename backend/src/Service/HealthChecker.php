<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\HealthStatus;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Psr\Log\LoggerInterface;

final readonly class HealthChecker
{
    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger,
    ) {
    }

    public function check(): HealthStatus
    {
        $database = $this->isDatabaseReachable();

        return new HealthStatus(healthy: $database, database: $database);
    }

    private function isDatabaseReachable(): bool
    {
        try {
            $this->connection->executeQuery('SELECT 1');

            return true;
        } catch (Exception $exception) {
            $this->logger->error('Health check could not reach the database.', ['exception' => $exception]);

            return false;
        }
    }
}
