<?php

declare(strict_types=1);

namespace App\Service\Ai;

use Anthropic\Client;
use Anthropic\ContractSpendLimitReachedException;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\EnforcedSpendLimitReachedException;
use Anthropic\Messages\Message;
use Anthropic\Messages\OutputConfig\Effort;
use Anthropic\Messages\StopReason;
use Anthropic\Messages\TextBlock;
use App\Dto\Ai\AiAnswer;
use App\Exception\Ai\AiAccessDeniedException;
use App\Exception\Ai\AiAnswerException;
use App\Exception\Ai\AiConfigurationException;
use App\Exception\Ai\AiException;
use App\Exception\Ai\AiRefusedException;
use App\Exception\Ai\AiRequestException;
use App\Exception\Ai\AiUnavailableException;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Claude through the official SDK, the only class that knows it.
 */
#[AsAlias(AiClient::class)]
final readonly class ClaudeClient implements AiClient
{
    // Otherwise the SDK would read it from the environment.
    private const string BASE_URL = 'https://api.anthropic.com';
    // The answer arrives in one piece, so the connection is silent until then.
    private const int TIMEOUT_SECONDS = 90;
    // The provider may ask for a long wait before a retry, so the user decides about it. The default of the SDK is 2.
    private const int MAX_RETRIES = 0;
    // Also holds what the model thinks before it answers.
    private const int MAX_OUTPUT_TOKENS = 16_000;

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(env: 'AI_API_KEY')]
        #[\SensitiveParameter]
        private string $apiKey,
        #[Autowire(env: 'AI_MODEL')]
        private string $model,
        #[Autowire(env: 'AI_EFFORT')]
        private string $effort,
    ) {
    }

    public function ask(string $instructions, string $input, array $schema): AiAnswer
    {
        $effort = Effort::tryFrom($this->effort);

        if ('' === $this->apiKey || '' === $this->model || !$effort instanceof Effort) {
            throw new AiConfigurationException(\sprintf('The AI is not set up, check %s.', match (true) {
                '' === $this->apiKey => 'AI_API_KEY', '' === $this->model => 'AI_MODEL', default => 'AI_EFFORT',
            }));
        }

        try {
            $message = $this->createClient()->messages->create(
                maxTokens: self::MAX_OUTPUT_TOKENS,
                messages: [['role' => 'user', 'content' => $input]],
                model: $this->model,
                outputConfig: ['effort' => $effort->value, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
                system: $instructions,
            );
        } catch (AnthropicException $exception) {
            throw $this->translate($exception);
        }

        return new AiAnswer($this->readData($message), $this->model, $message->usage->inputTokens, $message->usage->outputTokens);
    }

    private function createClient(): Client
    {
        return new Client(
            apiKey: $this->apiKey,
            baseUrl: self::BASE_URL,
            requestOptions: [
                'transporter' => new Psr18Client($this->httpClient)->withOptions([
                    'timeout' => self::TIMEOUT_SECONDS,
                    'max_duration' => self::TIMEOUT_SECONDS,
                ]),
                'maxRetries' => self::MAX_RETRIES,
            ],
            openTelemetry: false,
        );
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws AiException
     */
    private function readData(Message $message): array
    {
        if (StopReason::REFUSAL->value === $message->stopReason) {
            throw new AiRefusedException('The AI declined to work on this text.');
        }

        // E.g. cut off at the token limit, or not matching the schema.
        if (StopReason::END_TURN->value !== $message->stopReason) {
            throw new AiAnswerException(\sprintf('The answer of the AI is not usable (%s).', $message->stopReason ?? 'no stop reason'));
        }

        $texts = array_filter($message->content, static fn (object $block): bool => $block instanceof TextBlock);
        $data = json_decode(array_last($texts)->text ?? '', true);

        return \is_array($data) ? $data : throw new AiAnswerException('The answer of the AI is not valid JSON.');
    }

    private function translate(AnthropicException $exception): AiException
    {
        return match (true) {
            $exception instanceof AuthenticationException,
            $exception instanceof PaymentRequiredException,
            $exception instanceof PermissionDeniedException,
            // Not a matter of waiting, unlike other rate limits.
            $exception instanceof EnforcedSpendLimitReachedException,
            $exception instanceof ContractSpendLimitReachedException => new AiAccessDeniedException('The AI provider does not accept the API key, or the credit is used up.', previous: $exception),
            $exception instanceof NotFoundException => new AiConfigurationException('The AI provider does not know the model, check AI_MODEL.', previous: $exception),
            $exception instanceof APIConnectionException,
            $exception instanceof RateLimitException,
            $exception instanceof InternalServerException,
            $exception instanceof APIStatusException && $exception->status >= Response::HTTP_INTERNAL_SERVER_ERROR => new AiUnavailableException('The AI is not reachable, overloaded or did not answer in time.', previous: $exception),
            default => new AiRequestException('The AI provider did not accept the request: '.$exception->getMessage(), previous: $exception),
        };
    }
}
