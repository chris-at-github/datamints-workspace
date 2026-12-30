<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Ai;

use App\Exception\Ai\AiAccessDeniedException;
use App\Exception\Ai\AiAnswerException;
use App\Exception\Ai\AiConfigurationException;
use App\Exception\Ai\AiException;
use App\Exception\Ai\AiRefusedException;
use App\Exception\Ai\AiRequestException;
use App\Exception\Ai\AiUnavailableException;
use App\Service\Ai\ClaudeClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ClaudeClientTest extends TestCase
{
    private const string API_KEY = 'secret-key';
    private const array SCHEMA = ['type' => 'object', 'properties' => ['title' => ['type' => 'string']], 'required' => ['title'], 'additionalProperties' => false];

    public function testSendsTheRequestAndReadsTheAnswer(): void
    {
        $response = self::createAnswer('{"title":"Login"}');

        $answer = $this->createClient([$response])->ask('The rules', 'The text', self::SCHEMA);

        self::assertSame(['title' => 'Login'], $answer->data);
        self::assertSame('claude-test', $answer->model);
        self::assertSame(120, $answer->inputTokens);
        self::assertSame(45, $answer->outputTokens);
        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://api.anthropic.com/v1/messages', $response->getRequestUrl());
        self::assertContains('Authorization: Bearer '.self::API_KEY, $response->getRequestOptions()['headers']);
        self::assertEquals([
            'model' => 'claude-test',
            'max_tokens' => 16_000,
            'system' => 'The rules',
            'messages' => [['role' => 'user', 'content' => 'The text']],
            'output_config' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => self::SCHEMA]],
        ], json_decode($response->getRequestOptions()['body'], true));
        self::assertEquals(90, $response->getRequestOptions()['max_duration']);
    }

    /**
     * @param list<MockResponse>        $responses
     * @param class-string<AiException> $expectedException
     */
    #[DataProvider('provideFailures')]
    public function testReportsFailureWithoutKeyAndText(array $responses, string $expectedException): void
    {
        $sent = 0;

        try {
            $this->createClient(static function () use ($responses, &$sent): MockResponse {
                return $responses[$sent++];
            })->ask('The rules', 'private-text', self::SCHEMA);
            self::fail('An exception was expected.');
        } catch (AiException $exception) {
            self::assertInstanceOf($expectedException, $exception);
            self::assertStringNotContainsString(self::API_KEY, (string) $exception);
            self::assertStringNotContainsString('private-text', (string) $exception);
            self::assertSame(\count($responses), $sent);
        }
    }

    /**
     * @return iterable<string, array{list<MockResponse>, class-string<AiException>}>
     */
    public static function provideFailures(): iterable
    {
        yield 'refusal' => [[self::createAnswer('', 'refusal')], AiRefusedException::class];
        yield 'cut off' => [[self::createAnswer('{"title":"Lo', 'max_tokens')], AiAnswerException::class];
        yield 'schema not met' => [[self::createAnswer('{}', 'schema_enforcement_failed')], AiAnswerException::class];
        yield 'no JSON' => [[self::createAnswer('Here you are')], AiAnswerException::class];
        yield 'wrong key' => [[self::createError(401, 'authentication_error')], AiAccessDeniedException::class];
        yield 'no credit' => [[self::createError(402, 'billing_error')], AiAccessDeniedException::class];
        yield 'unknown model' => [[self::createError(404, 'not_found_error')], AiConfigurationException::class];
        yield 'invalid request' => [[self::createError(400, 'invalid_request_error')], AiRequestException::class];
        yield 'rate limit' => [[self::createError(429, 'rate_limit_error')], AiUnavailableException::class];
        yield 'overload' => [[self::createError(529, 'overloaded_error')], AiUnavailableException::class];
        yield 'timeout' => [[new MockResponse('', ['error' => 'Timeout'])], AiUnavailableException::class];
    }

    #[DataProvider('provideSettings')]
    public function testSendsNothingWithoutSettings(string $apiKey, string $model, string $effort, string $expectedName): void
    {
        try {
            // An unexpected request would end in another exception.
            new ClaudeClient(new MockHttpClient([]), $apiKey, $model, $effort)->ask('', '', self::SCHEMA);
            self::fail('An exception was expected.');
        } catch (AiConfigurationException $exception) {
            self::assertStringContainsString($expectedName, $exception->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function provideSettings(): iterable
    {
        yield 'no key' => ['', 'claude-test', 'medium', 'AI_API_KEY'];
        yield 'no model' => [self::API_KEY, '', 'medium', 'AI_MODEL'];
        yield 'unknown effort' => [self::API_KEY, 'claude-test', 'huge', 'AI_EFFORT'];
    }

    /**
     * @param list<MockResponse>|\Closure(): MockResponse $responses
     */
    private function createClient(array|\Closure $responses): ClaudeClient
    {
        return new ClaudeClient(new MockHttpClient($responses), self::API_KEY, 'claude-test', 'medium');
    }

    private static function createAnswer(string $text, string $stopReason = 'end_turn'): MockResponse
    {
        return new MockResponse(json_encode([
            'id' => 'msg_1',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-test',
            'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'x'], ['type' => 'text', 'text' => $text, 'citations' => null]],
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 120, 'output_tokens' => 45],
        ], \JSON_THROW_ON_ERROR), ['response_headers' => ['content-type' => 'application/json']]);
    }

    private static function createError(int $status, string $type): MockResponse
    {
        return new MockResponse(
            json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => 'Not possible.']], \JSON_THROW_ON_ERROR),
            ['http_code' => $status, 'response_headers' => ['content-type' => 'application/json']],
        );
    }
}
