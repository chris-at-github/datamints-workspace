<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\HealthChecker;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class HealthCheckerTest extends TestCase
{
    public function testReportsHealthyWhenDatabaseResponds(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');

        $status = new HealthChecker(self::createStub(Connection::class), $logger)->check();

        self::assertTrue($status->healthy);
        self::assertTrue($status->database);
    }

    public function testReportsAndLogsDatabaseFailure(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('executeQuery')->willThrowException(new InvalidArgumentException('Connection refused'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $status = new HealthChecker($connection, $logger)->check();

        self::assertFalse($status->healthy);
        self::assertFalse($status->database);
    }
}
