<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OdooCheckCommandTest extends KernelTestCase
{
    public function testShowsUserOfConfiguredKey(): void
    {
        $response = new MockResponse('{"lang":"de_DE","tz":"Europe/Berlin","uid":7}');

        $tester = $this->runCheck($response);

        $tester->assertCommandIsSuccessful();
        self::assertMatchesRegularExpression('/User id\s+7\s+Language\s+de_DE\s+Time zone\s+Europe\/Berlin/', $tester->getDisplay());
        self::assertStringNotContainsString('test-key', $tester->getDisplay());
        self::assertSame('https://odoo.test/json/2/res.users/context_get', $response->getRequestUrl());
        self::assertContains('Authorization: Bearer test-key', $response->getRequestOptions()['headers']);
    }

    public function testFailsWithMessageForInvalidKey(): void
    {
        $tester = $this->runCheck(new MockResponse('{"message":"Invalid apikey"}', ['http_code' => 401]));

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Odoo rejected the API key', $tester->getDisplay());
        self::assertStringNotContainsString('test-key', $tester->getDisplay());
    }

    private function runCheck(MockResponse $response): CommandTester
    {
        $kernel = self::bootKernel();
        self::getContainer()->set(HttpClientInterface::class, new MockHttpClient([$response]));

        $tester = new CommandTester(new Application($kernel)->find('app:odoo:check'));
        $tester->execute([]);

        return $tester;
    }
}
