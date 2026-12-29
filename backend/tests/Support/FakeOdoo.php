<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Answers like Odoo for two internal users (anna, ben), a portal user and a user with a second factor.
 */
final class FakeOdoo
{
    public const string PASSWORD = 'correct-password';

    private const array USERS = [
        'anna' => ['id' => 11, 'name' => 'Anna Example', 'key' => 'key-of-anna'],
        'ben' => ['id' => 12, 'name' => 'Ben Example', 'key' => 'key-of-ben'],
        'portal' => ['id' => 13, 'name' => 'Portal Example', 'key' => 'key-of-portal'],
    ];

    public readonly FakeOdooRecords $records;
    public bool $reachable = true;
    public bool $acceptsKeys = true;

    /** @var list<string> */
    public array $requestedPaths = [];

    /** @var list<string> */
    public array $endedSessions = [];

    public function __construct()
    {
        $this->records = new FakeOdooRecords();
    }

    public function createHttpClient(): MockHttpClient
    {
        return new MockHttpClient($this->answer(...));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function answer(string $method, string $url, array $options): ResponseInterface
    {
        if (!$this->reachable) {
            throw new TransportException('Could not resolve host');
        }

        $path = (string) parse_url($url, \PHP_URL_PATH);
        $this->requestedPaths[] = $path;
        $body = json_decode((string) $options['body'], true, flags: \JSON_THROW_ON_ERROR);

        if (1 === preg_match('~^/json/2/([a-z.]+)/(search_read|search_count)$~', $path, $matches) && isset($this->records->models[$matches[1]])) {
            return $this->answerWithKey($options['headers'], function (array $user) use ($matches, $body): array|int {
                $records = $this->records->search($matches[1], $body, $user['id']);

                return 'search_count' === $matches[2] ? \count($records) : $records;
            });
        }

        return match ($path) {
            '/web/session/authenticate' => $this->authenticate($body['params']),
            '/web/session/destroy' => $this->endSession($options['headers']),
            '/json/2/res.users/context_get' => $this->answerWithKey($options['headers'], static fn (array $user): array => ['lang' => 'de_DE', 'tz' => 'Europe/Berlin', 'uid' => $user['id']]),
            '/json/2/res.users/read' => $this->answerWithKey($options['headers'], static fn (array $user): array => [['id' => $user['id'], 'email' => $user['id'].'@example.com']]),
            default => new MockResponse('{"message":"Not found"}', ['http_code' => 404]),
        };
    }

    /**
     * @param array{db: string, login: string, password: string} $parameters
     */
    private function authenticate(array $parameters): MockResponse
    {
        if ('two-factor' === $parameters['login']) {
            return $this->rpc(['result' => ['uid' => null]]);
        }

        $user = self::USERS[$parameters['login']] ?? null;

        if (null === $user || self::PASSWORD !== $parameters['password'] || 'test-database' !== $parameters['db']) {
            return $this->rpc(['error' => ['message' => 'Odoo Server Error', 'data' => ['name' => 'odoo.exceptions.AccessDenied']]]);
        }

        return $this->rpc(['result' => [
            'uid' => $user['id'],
            'name' => $user['name'],
            'is_internal_user' => 'portal' !== $parameters['login'],
            'user_context' => ['lang' => 'de_DE', 'tz' => 'Europe/Berlin', 'uid' => $user['id']],
        ]], ['Set-Cookie' => 'session_id=session-of-'.$parameters['login'].'; Path=/; HttpOnly']);
    }

    /**
     * @param list<string> $headers
     */
    private function endSession(array $headers): MockResponse
    {
        foreach ($headers as $header) {
            if (str_starts_with($header, 'Cookie: session_id=')) {
                $this->endedSessions[] = substr($header, \strlen('Cookie: session_id='));
            }
        }

        return $this->rpc(['result' => null]);
    }

    /**
     * @param list<string>                                             $headers
     * @param \Closure(array{id: int}): (array<int|string, mixed>|int) $answer
     */
    private function answerWithKey(array $headers, \Closure $answer): MockResponse
    {
        foreach (self::USERS as $user) {
            if ($this->acceptsKeys && \in_array('Authorization: Bearer '.$user['key'], $headers, true)) {
                return new MockResponse(json_encode($answer($user), \JSON_THROW_ON_ERROR));
            }
        }

        return new MockResponse('{"message":"Invalid apikey"}', ['http_code' => 401]);
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers
     */
    private function rpc(array $body, array $headers = []): MockResponse
    {
        return new MockResponse(json_encode(['jsonrpc' => '2.0', 'id' => null, ...$body], \JSON_THROW_ON_ERROR), ['response_headers' => $headers]);
    }
}
