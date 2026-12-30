<?php

declare(strict_types=1);

namespace App\Service\Odoo;

use App\Dto\Odoo\OdooUser;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRejectedException;
use App\Exception\Odoo\OdooRequestException;
use App\Exception\Odoo\OdooUnauthorizedException;
use App\Exception\Odoo\OdooUnreachableException;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client for the Odoo External JSON-2 API that acts for one user, created by the OdooClientFactory.
 */
#[Exclude]
final class OdooClient
{
    private const int IDLE_TIMEOUT_SECONDS = 10;
    private const int MAX_DURATION_SECONDS = 30;
    private const array GATEWAY_ERRORS = [Response::HTTP_BAD_GATEWAY, Response::HTTP_SERVICE_UNAVAILABLE, Response::HTTP_GATEWAY_TIMEOUT];

    // Every other method counts as writing, so a new one cannot get past the switch.
    private const array READING_METHODS = ['default_get', 'onchange', 'read', 'search_count', 'search_read'];

    /** @var array<array-key, mixed>|null */
    private ?array $userContext = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $baseUrl,
        #[\SensitiveParameter]
        private readonly string $apiKey,
        private readonly OdooConfiguration $configuration,
        /** @var (\Closure(): void)|null */
        private readonly ?\Closure $onRejectedKey = null,
    ) {
    }

    /**
     * @throws OdooException
     */
    public function getUser(): OdooUser
    {
        $context = $this->getUserContext();
        $id = $context['uid'] ?? null;
        $language = $context['lang'] ?? null;
        $timeZone = $context['tz'] ?? null;

        if (!\is_int($id)) {
            throw new OdooRequestException('Odoo did not return the user of the API key.');
        }

        // Odoo returns false for empty fields.
        return new OdooUser($id, \is_string($language) ? $language : null, \is_string($timeZone) ? $timeZone : null);
    }

    /**
     * Calls a model method with named parameters, "ids" selects the records of record methods.
     *
     * Each call is its own transaction in Odoo. It runs in the user's context, because without a language Odoo returns
     * and searches translated names in English. A context in the parameters is merged over it.
     *
     * @param array<string, mixed> $parameters
     * @param int                  $idleSeconds how long Odoo may be silent, e.g. while it receives a large request
     *
     * @throws OdooException
     */
    public function call(string $model, string $method, array $parameters = [], int $idleSeconds = self::IDLE_TIMEOUT_SECONDS): mixed
    {
        if (!\in_array($method, self::READING_METHODS, true)) {
            $this->configuration->requireWriting();
        }

        $context = $parameters['context'] ?? [];

        if (!\is_array($context)) {
            throw new \InvalidArgumentException('The Odoo context must be an array.');
        }

        $parameters['context'] = (object) array_replace($this->getUserContext(), $context);

        return $this->request($model, $method, $parameters, $idleSeconds);
    }

    /**
     * Asked once per client and therefore per user.
     *
     * @return array<array-key, mixed>
     */
    private function getUserContext(): array
    {
        if (null === $this->userContext) {
            $context = $this->request('res.users', 'context_get');

            if (!\is_array($context)) {
                throw new OdooRequestException('Odoo did not return the user of the API key.');
            }

            $this->userContext = $context;
        }

        return $this->userContext;
    }

    /**
     * Requests are never repeated, a repeated write could create duplicates.
     *
     * @param array<string, mixed> $parameters
     */
    private function request(string $model, string $method, array $parameters = [], int $idleSeconds = self::IDLE_TIMEOUT_SECONDS): mixed
    {
        try {
            $response = $this->httpClient->request('POST', \sprintf('%s/json/2/%s/%s', $this->baseUrl, $model, $method), [
                'auth_bearer' => $this->apiKey,
                // An empty array would be encoded as a list, Odoo expects an object.
                'json' => (object) $parameters,
                'max_redirects' => 0,
                'timeout' => $idleSeconds,
                'max_duration' => self::MAX_DURATION_SECONDS,
            ]);
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (TransportExceptionInterface $exception) {
            throw new OdooUnreachableException('Odoo is not reachable or did not answer in time.', previous: $exception);
        }

        if (Response::HTTP_UNAUTHORIZED === $status) {
            $this->onRejectedKey?->__invoke();

            throw new OdooUnauthorizedException('Odoo rejected the API key, it is wrong or expired.', $status);
        }

        $body = json_decode($content, true);

        if (Response::HTTP_OK !== $status) {
            // The "debug" field of the answer holds the server traceback and is left out on purpose.
            $isReported = \is_array($body) && \is_string($body['message'] ?? null);
            $message = $isReported ? $body['message'] : 'no error message';

            $text = \sprintf('Odoo answered %d for %s.%s: %s', $status, $model, $method, $message);

            // A gateway in front of Odoo does not know whether Odoo finished the call.
            throw $isReported && !\in_array($status, self::GATEWAY_ERRORS, true) ? new OdooRejectedException($text, $status, $message) : new OdooRequestException($text, $status);
        }

        if (\JSON_ERROR_NONE !== json_last_error()) {
            throw new OdooRequestException(\sprintf('Odoo did not answer with JSON for %s.%s.', $model, $method));
        }

        return $body;
    }
}
