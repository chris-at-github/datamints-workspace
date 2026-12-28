<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthTest extends WebTestCase
{
    public function testHealthyWithSeparateTestDatabase(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/health');

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString('{"healthy":true,"database":true}', (string) $client->getResponse()->getContent());
        self::assertSame('db_test', self::getContainer()->get(Connection::class)->getDatabase());
    }

    public function testUnavailableWhenDatabaseIsUnreachable(): void
    {
        $databaseUrl = $_ENV['DATABASE_URL'];
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = 'mysql://db:db@127.0.0.1:1/db?serverVersion=11.8.0-MariaDB';

        try {
            $client = self::createClient();
            $client->request('GET', '/api/health');
        } finally {
            $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $databaseUrl;
        }

        self::assertResponseStatusCodeSame(503);
        self::assertJsonStringEqualsJsonString('{"healthy":false,"database":false}', (string) $client->getResponse()->getContent());
    }
}
