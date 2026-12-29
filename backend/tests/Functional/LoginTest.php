<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Tests\Support\FakeOdoo;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\CookieJar;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class LoginTest extends WebTestCase
{
    private KernelBrowser $client;
    private FakeOdoo $odoo;

    protected function setUp(): void
    {
        // The session cookie is only sent over HTTPS.
        $this->client = self::createClient(server: ['HTTPS' => 'on']);
        // Keeps the fake Odoo between the requests of a test.
        $this->client->disableReboot();
        $this->odoo = new FakeOdoo();

        $container = self::getContainer();
        $container->set(HttpClientInterface::class, $this->odoo->createHttpClient());
        $container->get(Connection::class)->executeStatement('DELETE FROM app_user');
        $container->get('cache.rate_limiter')->clear();
    }

    public function testLoginReturnsProfileAndStartsSession(): void
    {
        $profile = $this->login('anna');

        self::assertResponseIsSuccessful();
        self::assertIsInt($profile['id']);
        unset($profile['id']);
        $expected = ['name' => 'Anna Example', 'email' => null, 'language' => 'de_DE', 'timeZone' => 'Europe/Berlin', 'odooKeyStatus' => 'missing'];
        self::assertSame($expected, $profile);
        self::assertSame(['session-of-anna'], $this->odoo->endedSessions);

        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        self::assertTrue($cookie->isHttpOnly());
        self::assertTrue($cookie->isSecure());
        self::assertSame('strict', $cookie->getSameSite());

        $this->send('GET', '/api/me');
        self::assertResponseIsSuccessful();
        self::assertSame('Anna Example', $this->json()['name']);
    }

    public function testRepeatedLoginKeepsUserAndKey(): void
    {
        $first = $this->login('anna');
        $this->storeKey('key-of-anna');

        $second = $this->login('anna');

        self::assertSame($first['id'], $second['id']);
        self::assertSame('valid', $second['odooKeyStatus']);
    }

    /**
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function provideRejectedLogins(): iterable
    {
        yield 'wrong password' => ['anna', 'wrong-password', 401, 'invalid_credentials'];
        yield 'unknown user' => ['nobody', FakeOdoo::PASSWORD, 401, 'invalid_credentials'];
        yield 'portal user' => ['portal', FakeOdoo::PASSWORD, 403, 'external_user'];
        yield 'second factor' => ['two-factor', FakeOdoo::PASSWORD, 403, 'two_factor_not_supported'];
    }

    #[DataProvider('provideRejectedLogins')]
    public function testRejectedLoginHasOwnCodeAndNoSession(string $username, string $password, int $status, string $code): void
    {
        $problem = $this->login($username, $password);

        $this->assertProblem($status, $code, $problem);
        self::assertStringNotContainsString($password, (string) $this->client->getResponse()->getContent());

        $this->send('GET', '/api/me');
        self::assertResponseStatusCodeSame(401);
    }

    public function testPortalUserLeavesNoOdooSession(): void
    {
        $this->login('portal');

        self::assertSame(['session-of-portal'], $this->odoo->endedSessions);
    }

    public function testUnreachableOdooIsReported(): void
    {
        $this->odoo->reachable = false;

        $this->assertProblem(503, 'odoo_unreachable', $this->login('anna'));
    }

    public function testTooManyAttemptsAreStoppedBeforeOdoo(): void
    {
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $this->assertProblem(401, 'invalid_credentials', $this->login('anna', 'wrong-password'));
        }

        $this->assertProblem(429, 'too_many_attempts', $this->login('anna'));
        self::assertCount(5, $this->odoo->requestedPaths);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function provideMalformedLogins(): iterable
    {
        yield 'no JSON' => ['{', 'application/json', 400];
        yield 'missing password' => ['{"username":"anna"}', 'application/json', 400];
        yield 'wrong type' => ['{"username":"anna","password":["secret"]}', 'application/json', 400];
        yield 'empty password' => ['{"username":"anna","password":""}', 'application/json', 400];
        yield 'form' => ['username=anna&password=secret', 'application/x-www-form-urlencoded', 415];
    }

    #[DataProvider('provideMalformedLogins')]
    public function testMalformedLoginIsRejectedWithoutOdoo(string $content, string $contentType, int $status): void
    {
        $this->client->request('POST', '/api/login', server: ['CONTENT_TYPE' => $contentType], content: $content);

        self::assertResponseStatusCodeSame($status);
        self::assertSame([], $this->odoo->requestedPaths);
        self::assertStringNotContainsString('secret', (string) $this->client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideProtectedEndpoints(): iterable
    {
        yield 'profile' => ['GET', '/api/me'];
        yield 'key' => ['PUT', '/api/me/odoo-key'];
        yield 'status' => ['GET', '/api/odoo/status'];
        yield 'logout' => ['POST', '/api/logout'];
    }

    #[DataProvider('provideProtectedEndpoints')]
    public function testEndpointsNeedLogin(string $method, string $path): void
    {
        $this->send($method, $path, ['apiKey' => 'key-of-anna']);

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
    }

    public function testLogoutInvalidatesSession(): void
    {
        $this->login('anna');
        $cookies = $this->client->getCookieJar()->all();

        $this->send('POST', '/api/logout');
        self::assertResponseStatusCodeSame(204);

        // Also with the old cookie.
        foreach ($cookies as $cookie) {
            $this->client->getCookieJar()->set($cookie);
        }
        $this->send('GET', '/api/me');
        self::assertResponseStatusCodeSame(401);
    }

    public function testStoresKeyOnlyEncrypted(): void
    {
        $this->login('anna');

        $profile = $this->storeKey('key-of-anna ');

        self::assertResponseIsSuccessful();
        self::assertSame('valid', $profile['odooKeyStatus']);
        self::assertSame('11@example.com', $profile['email']);
        self::assertStringNotContainsString('key-of-anna', (string) $this->client->getResponse()->getContent());

        $stored = self::getContainer()->get(Connection::class)->fetchOne('SELECT encrypted_odoo_key FROM app_user');
        self::assertIsString($stored);
        self::assertStringNotContainsString('key-of-anna', $stored.base64_decode($stored, true));

        $this->send('GET', '/api/odoo/status');
        self::assertSame(['status' => 'connected'], $this->json());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRejectedKeys(): iterable
    {
        yield 'unknown key' => ['wrong-key', 'odoo_key_rejected'];
        yield 'key of another user' => ['key-of-ben', 'odoo_key_of_other_user'];
        yield 'empty key' => [' ', 'odoo_key_malformed'];
        yield 'key with space' => ['wrong key', 'odoo_key_malformed'];
    }

    #[DataProvider('provideRejectedKeys')]
    public function testRejectsKeyAndKeepsStoredOne(string $key, string $code): void
    {
        $this->login('anna');
        $this->storeKey('key-of-anna');

        $this->assertProblem(422, $code, $this->storeKey($key));

        $this->send('GET', '/api/odoo/status');
        self::assertSame(['status' => 'connected'], $this->json());
    }

    public function testStatusFollowsOdooWithoutEndingTheSession(): void
    {
        $this->login('anna');
        $this->send('GET', '/api/odoo/status');
        self::assertSame(['status' => 'key_missing'], $this->json());

        $this->storeKey('key-of-anna');
        $this->odoo->reachable = false;
        $this->send('GET', '/api/odoo/status');
        self::assertSame(['status' => 'unreachable'], $this->json());

        $this->odoo->reachable = true;
        $this->odoo->acceptsKeys = false;
        $this->send('GET', '/api/odoo/status');
        self::assertSame(['status' => 'key_rejected'], $this->json());

        $this->send('GET', '/api/me');
        self::assertSame('rejected', $this->json()['odooKeyStatus']);
    }

    public function testUsersOnlySeeTheirOwnData(): void
    {
        $this->login('anna');
        $this->storeKey('key-of-anna');
        $annasCookies = $this->client->getCookieJar()->all();

        $this->client->getCookieJar()->clear();
        $this->login('ben');
        $this->send('GET', '/api/me');
        $ben = $this->json();
        self::assertSame('Ben Example', $ben['name']);
        self::assertSame('missing', $ben['odooKeyStatus']);

        $this->replaceCookies($this->client->getCookieJar(), $annasCookies);
        $this->send('GET', '/api/me');
        $anna = $this->json();
        self::assertSame('Anna Example', $anna['name']);
        self::assertSame('valid', $anna['odooKeyStatus']);
    }

    public function testSessionEndsWhenUserIsDeleted(): void
    {
        $this->login('anna');
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->createQuery('DELETE FROM '.User::class.' u')->execute();

        $this->send('GET', '/api/me');

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @param array<\Symfony\Component\BrowserKit\Cookie> $cookies
     */
    private function replaceCookies(CookieJar $jar, array $cookies): void
    {
        $jar->clear();

        foreach ($cookies as $cookie) {
            $jar->set($cookie);
        }
    }

    /**
     * @return array<mixed>
     */
    private function login(string $username, string $password = FakeOdoo::PASSWORD): array
    {
        $this->send('POST', '/api/login', ['username' => $username, 'password' => $password]);

        return $this->json();
    }

    /**
     * @return array<mixed>
     */
    private function storeKey(string $key): array
    {
        $this->send('PUT', '/api/me/odoo-key', ['apiKey' => $key]);

        return $this->json();
    }

    /**
     * @param array<string, string>|null $data
     */
    private function send(string $method, string $path, ?array $data = null): void
    {
        $this->client->request($method, $path, server: ['CONTENT_TYPE' => 'application/json'], content: null === $data ? null : json_encode($data, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /**
     * @param array<mixed> $problem
     */
    private function assertProblem(int $status, string $code, array $problem): void
    {
        self::assertResponseStatusCodeSame($status);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        self::assertSame($code, $problem['code']);
    }
}
