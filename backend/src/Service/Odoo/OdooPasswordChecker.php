<?php

declare(strict_types=1);

namespace App\Service\Odoo;

use App\Dto\Odoo\OdooIdentity;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooExternalUserException;
use App\Exception\Odoo\OdooInvalidCredentialsException;
use App\Exception\Odoo\OdooRequestException;
use App\Exception\Odoo\OdooTwoFactorException;
use App\Exception\Odoo\OdooUnreachableException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Checks a password with the login of the Odoo web client, because the JSON-2 API only accepts API keys.
 */
final readonly class OdooPasswordChecker
{
    private const int IDLE_TIMEOUT_SECONDS = 10;
    private const int MAX_DURATION_SECONDS = 20;

    public function __construct(
        private HttpClientInterface $httpClient,
        private OdooConfiguration $configuration,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws OdooException
     */
    public function check(string $username, #[\SensitiveParameter] string $password): OdooIdentity
    {
        $parameters = ['db' => $this->configuration->getDatabase(), 'login' => $username, 'password' => $password];

        try {
            $response = $this->request('/web/session/authenticate', $parameters);
            $status = $response->getStatusCode();
            $body = json_decode($response->getContent(false), true);
            $sessionId = $this->findSessionId($response);
        } catch (TransportExceptionInterface $exception) {
            throw new OdooUnreachableException('Odoo is not reachable or did not answer in time.', previous: $exception);
        }

        // Only the password check is needed, the Odoo session must not stay open.
        if (null !== $sessionId) {
            $this->endOdooSession($sessionId);
        }

        if (Response::HTTP_OK !== $status || !\is_array($body)) {
            throw new OdooRequestException(\sprintf('Odoo answered %d for the login.', $status), $status);
        }

        return $this->readIdentity($body);
    }

    /**
     * @param array<mixed> $body
     */
    private function readIdentity(array $body): OdooIdentity
    {
        $errorName = $body['error']['data']['name'] ?? null;

        if ('odoo.exceptions.AccessDenied' === $errorName) {
            throw new OdooInvalidCredentialsException('The user name or the password is wrong.');
        }

        $result = $body['result'] ?? null;

        if (isset($body['error']) || !\is_array($result) || !\array_key_exists('uid', $result)) {
            throw new OdooRequestException(\sprintf('Odoo could not process the login: %s', \is_string($errorName) ? $errorName : 'unexpected answer'));
        }

        if (null === $result['uid']) {
            throw new OdooTwoFactorException('Odoo asks for a second factor, which is not supported.');
        }

        if (true !== ($result['is_internal_user'] ?? null)) {
            throw new OdooExternalUserException('Only internal Odoo users can sign in.');
        }

        $id = $result['uid'];
        $name = $result['name'] ?? null;

        if (!\is_int($id) || !\is_string($name)) {
            throw new OdooRequestException('Odoo did not return the user of the login.');
        }

        // Odoo returns false for empty fields.
        $language = $result['user_context']['lang'] ?? null;
        $timeZone = $result['user_context']['tz'] ?? null;

        return new OdooIdentity($id, $name, \is_string($language) ? $language : null, \is_string($timeZone) ? $timeZone : null);
    }

    private function findSessionId(ResponseInterface $response): ?string
    {
        foreach ($response->getHeaders(false)['set-cookie'] ?? [] as $header) {
            $cookie = Cookie::fromString($header);

            if ('session_id' === $cookie->getName()) {
                return $cookie->getValue();
            }
        }

        return null;
    }

    private function endOdooSession(#[\SensitiveParameter] string $sessionId): void
    {
        try {
            $status = $this->request('/web/session/destroy', [], ['Cookie' => 'session_id='.$sessionId])->getStatusCode();
        } catch (TransportExceptionInterface) {
            $status = null;
        }

        // The login itself is not affected, Odoo ends the session on its own later.
        if (Response::HTTP_OK !== $status) {
            $this->logger->warning('The Odoo session of a login could not be ended.', ['status' => $status]);
        }
    }

    /**
     * @param array<string, string> $parameters
     * @param array<string, string> $headers
     */
    private function request(string $path, #[\SensitiveParameter] array $parameters, #[\SensitiveParameter] array $headers = []): ResponseInterface
    {
        return $this->httpClient->request('POST', $this->configuration->getBaseUrl().$path, [
            'headers' => $headers,
            'json' => ['jsonrpc' => '2.0', 'method' => 'call', 'params' => (object) $parameters],
            'max_redirects' => 0,
            'timeout' => self::IDLE_TIMEOUT_SECONDS,
            'max_duration' => self::MAX_DURATION_SECONDS,
        ]);
    }
}
