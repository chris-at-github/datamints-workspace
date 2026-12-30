<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Odoo;

use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRejectedException;
use App\Exception\Odoo\OdooRequestException;
use App\Exception\Odoo\OdooUnauthorizedException;
use App\Exception\Odoo\OdooUnreachableException;
use App\Exception\Odoo\OdooWritingDisabledException;
use App\Service\Odoo\OdooClient;
use App\Service\Odoo\OdooClientFactory;
use App\Service\Odoo\OdooConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OdooClientTest extends TestCase
{
    private const string API_KEY = 'secret-key';
    private const string CONTEXT = '{"lang":"de_DE","tz":"Europe/Berlin","uid":7}';

    public function testReadsUserOfApiKey(): void
    {
        $response = new MockResponse(self::CONTEXT);

        $user = $this->createClient($response)->getUser();

        self::assertSame(7, $user->id);
        self::assertSame('de_DE', $user->language);
        self::assertSame('Europe/Berlin', $user->timeZone);
        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://odoo.test/json/2/res.users/context_get', $response->getRequestUrl());
        self::assertSame('{}', $response->getRequestOptions()['body']);
        self::assertContains('Authorization: Bearer secret-key', $response->getRequestOptions()['headers']);
    }

    public function testTreatsEmptyOdooFieldsAsNull(): void
    {
        $user = $this->createClient(new MockResponse('{"lang":false,"tz":false,"uid":7}'))->getUser();

        self::assertNull($user->language);
        self::assertNull($user->timeZone);
    }

    public function testSendsUserContextWithEveryCallAndReadsItOnce(): void
    {
        $first = new MockResponse('[]');
        $second = new MockResponse('true');
        $client = $this->createClient(new MockResponse(self::CONTEXT), $first, $second);

        self::assertSame([], $client->call('res.partner', 'search_read', ['fields' => ['name']]));
        self::assertTrue($client->call('res.partner', 'write', ['context' => ['lang' => 'en_US']]));

        self::assertJsonStringEqualsJsonString('{"fields":["name"],"context":{"lang":"de_DE","tz":"Europe/Berlin","uid":7}}', $first->getRequestOptions()['body']);
        self::assertJsonStringEqualsJsonString('{"context":{"lang":"en_US","tz":"Europe/Berlin","uid":7}}', $second->getRequestOptions()['body']);
    }

    public function testClientsWithDifferentKeysDoNotShareUserData(): void
    {
        $httpClient = new MockHttpClient(static fn (string $method, string $url, array $options): MockResponse => new MockResponse(
            \in_array('Authorization: Bearer key-a', $options['headers'], true) ? '{"uid":1}' : '{"uid":2}',
        ));
        $factory = new OdooClientFactory($httpClient, new OdooConfiguration('https://odoo.test'));
        $clientA = $factory->create('key-a');
        $clientB = $factory->create('key-b');

        self::assertSame(1, $clientA->getUser()->id);
        self::assertSame(2, $clientB->getUser()->id);
        self::assertSame(1, $clientA->getUser()->id);
    }

    /**
     * @param class-string<OdooException> $expectedException
     */
    #[DataProvider('provideFailures')]
    public function testReportsFailureWithoutKeyAndTraceback(MockResponse $response, string $expectedException, string $expectedMessage): void
    {
        try {
            $this->createClient($response)->getUser();
            self::fail('An exception was expected.');
        } catch (OdooException $exception) {
            self::assertInstanceOf($expectedException, $exception);
            self::assertStringContainsString($expectedMessage, $exception->getMessage());
            self::assertStringNotContainsString(self::API_KEY, (string) $exception);
            self::assertStringNotContainsString('server-internals', (string) $exception);
        }
    }

    /**
     * @return iterable<string, array{MockResponse, class-string<OdooException>, string}>
     */
    public static function provideFailures(): iterable
    {
        yield 'invalid key' => [new MockResponse('{"message":"Invalid apikey"}', ['http_code' => 401]), OdooUnauthorizedException::class, 'wrong or expired'];
        yield 'network error' => [new MockResponse('', ['error' => 'Could not resolve host']), OdooUnreachableException::class, 'not reachable'];
        yield 'Odoo error' => [new MockResponse('{"message":"Access denied","debug":"server-internals"}', ['http_code' => 403]), OdooRejectedException::class, '403 for res.users.context_get: Access denied'];
        yield 'server error without JSON' => [new MockResponse('<html>', ['http_code' => 502]), OdooRequestException::class, '502 for res.users.context_get: no error message'];
        yield 'gateway error with JSON' => [new MockResponse('{"message":"Timeout"}', ['http_code' => 504]), OdooRequestException::class, '504'];
        yield 'redirect' => [new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'https://other.test']]), OdooRequestException::class, '302'];
        yield 'answer without JSON' => [new MockResponse('<html>'), OdooRequestException::class, 'did not answer with JSON'];
        yield 'answer without user' => [new MockResponse('{}'), OdooRequestException::class, 'did not return the user'];
    }

    public function testOnlyReadsIfWritingIsSwitchedOff(): void
    {
        $httpClient = new MockHttpClient([new MockResponse(self::CONTEXT), new MockResponse('[]')]);
        $client = new OdooClientFactory($httpClient, new OdooConfiguration('https://odoo.test'))->create(self::API_KEY);

        self::assertSame([], $client->call('res.partner', 'search_read'));

        try {
            $client->call('res.partner', 'unlink', ['ids' => [1]]);
            self::fail('An exception was expected.');
        } catch (OdooWritingDisabledException) {
            self::assertSame(2, $httpClient->getRequestsCount());
        }
    }

    private function createClient(MockResponse ...$responses): OdooClient
    {
        return new OdooClientFactory(new MockHttpClient($responses), new OdooConfiguration('https://odoo.test/', isWritingEnabled: true))->create(self::API_KEY);
    }
}
