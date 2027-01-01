<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\Ai\AiClient;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Functional tests of endpoints that need a signed-in user and fakes of Odoo and the AI.
 */
abstract class ApiTestCase extends WebTestCase
{
    protected const array INITIALIZATION = ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1.0.0']];

    protected KernelBrowser $client;
    protected FakeOdoo $odoo;
    protected FakeAi $ai;

    protected function setUp(): void
    {
        // The session cookie is only sent over HTTPS.
        $this->client = self::createClient(server: ['HTTPS' => 'on']);
        // Keeps the fake Odoo between the requests of a test.
        $this->client->disableReboot();
        $this->odoo = new FakeOdoo();
        $this->ai = new FakeAi();

        $container = self::getContainer();
        $container->set(HttpClientInterface::class, $this->odoo->createHttpClient());
        $container->set(AiClient::class, $this->ai);
        $connection = $container->get(Connection::class);

        foreach (['app_user', 'odoo_ticket', 'odoo_group'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }

        $container->get('cache.rate_limiter')->clear();
        array_map(unlink(...), $this->getFilePaths());
    }

    protected function signIn(string $username, bool $withKey = true): void
    {
        $this->client->getCookieJar()->clear();
        $this->send('POST', '/api/login', ['username' => $username, 'password' => FakeOdoo::PASSWORD]);
        self::assertResponseIsSuccessful();

        if ($withKey) {
            $this->send('PUT', '/api/me/odoo-key', ['apiKey' => 'key-of-'.$username]);
            self::assertResponseIsSuccessful();
        }
    }

    /**
     * @param array<string, mixed>|null $data
     */
    protected function send(string $method, string $path, ?array $data = null): void
    {
        $this->client->request($method, $path, server: ['CONTENT_TYPE' => 'application/json'], content: null === $data ? null : json_encode($data, \JSON_THROW_ON_ERROR));
    }

    /**
     * With the current version of the draft, as if its page was just loaded.
     *
     * @param string                    $path   of the draft
     * @param string                    $suffix of the endpoint, may have a query
     * @param array<string, mixed>|null $data
     */
    protected function sendToDraft(string $method, string $path, string $suffix = '', ?array $data = null): void
    {
        $version = (int) self::getContainer()->get(Connection::class)->fetchOne('SELECT version FROM ticket_draft WHERE id = ?', [basename($path)]);

        if ('DELETE' === $method) {
            $this->send($method, $path.$suffix.(str_contains($suffix, '?') ? '&' : '?').'version='.$version);
        } else {
            $this->send($method, $path.$suffix, ['version' => $version, ...$data ?? []]);
        }
    }

    protected function createToken(): string
    {
        $this->send('POST', '/api/me/mcp-token');
        self::assertResponseStatusCodeSame(201);

        return $this->json()['token'];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<mixed>
     */
    protected function callTool(string $token, string $tool, array $arguments = []): array
    {
        $this->callMcp($token, 'initialize', self::INITIALIZATION);
        $session = $this->client->getResponse()->headers->get('Mcp-Session-Id');

        return $this->callMcp($token, 'tools/call', ['name' => $tool, 'arguments' => (object) $arguments], $session);
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array<mixed>
     */
    protected function callMcp(string $token, string $method, array $parameters, ?string $session = null): array
    {
        $this->requestMcp($token, $method, $parameters, $session);
        self::assertResponseIsSuccessful();
        $answer = $this->json();
        self::assertArrayHasKey('result', $answer, (string) json_encode($answer));

        return $answer['result'];
    }

    /**
     * @param array<string, mixed> $parameters
     */
    protected function requestMcp(?string $token, string $method, array $parameters, ?string $session = null): void
    {
        $this->client->request('POST', '/api/mcp', server: array_filter([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json, text/event-stream',
            'HTTP_AUTHORIZATION' => null === $token ? null : 'Bearer '.$token,
            'HTTP_MCP_SESSION_ID' => $session,
        ], static fn (?string $value): bool => null !== $value), content: json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $parameters], \JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<mixed> $answer
     */
    protected function assertToolError(string $message, array $answer): void
    {
        self::assertTrue($answer['isError'] ?? false, (string) json_encode($answer));
        self::assertStringContainsString($message, $answer['content'][0]['text']);
    }

    protected function upload(string $path, string $name = 'notes.txt', string $content = 'Some notes'): void
    {
        $source = (string) tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($source, $content);
        $this->client->request('POST', $path, files: ['file' => new UploadedFile($source, $name, test: true)]);

        // A refused file is not moved.
        if (is_file($source)) {
            unlink($source);
        }
    }

    /**
     * @return array<string, string> contents by the names of the local copies
     */
    protected function getStoredFiles(): array
    {
        $contents = [];

        foreach ($this->getFilePaths() as $path) {
            $contents[basename($path)] = (string) file_get_contents($path);
        }

        return $contents;
    }

    /**
     * @return array<mixed>
     */
    protected function get(string $path): array
    {
        $this->send('GET', $path);
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    /**
     * @return array<mixed>
     */
    protected function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    protected function assertProblem(int $status, string $code): void
    {
        self::assertResponseStatusCodeSame($status);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame($code, $this->json()['code']);
    }

    /**
     * @return list<string>
     */
    private function getFilePaths(): array
    {
        $paths = glob(self::getContainer()->getParameter('kernel.project_dir').'/var/ticket-files-test/*');

        return false === $paths ? [] : $paths;
    }
}
