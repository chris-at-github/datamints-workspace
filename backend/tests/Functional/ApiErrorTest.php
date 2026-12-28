<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ExceptionThrower;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ApiErrorTest extends WebTestCase
{
    protected function tearDown(): void
    {
        ExceptionThrower::$exception = null;
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function clientErrors(): iterable
    {
        yield 'unknown route' => ['GET', '/api/unknown', 404];
        yield 'api root' => ['GET', '/api', 404];
        yield 'wrong method' => ['DELETE', '/api/health', 405];
    }

    #[DataProvider('clientErrors')]
    public function testErrorsAreProblemDetailsEvenForBrowsers(string $method, string $path, int $status): void
    {
        $client = self::createClient(['debug' => false]);

        $client->request($method, $path, server: ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseStatusCodeSame($status);
        self::assertSame($status, $this->problem($client)['status']);
    }

    public function testValidationErrorsListTheViolations(): void
    {
        $violation = new ConstraintViolation('Must be positive', null, [], null, 'duration', -1);
        $client = $this->createFailingClient(new UnprocessableEntityHttpException('', new ValidationFailedException(null, new ConstraintViolationList([$violation]))));

        $client->request('GET', '/api/health');

        self::assertResponseStatusCodeSame(422);
        $violations = $this->problem($client)['violations'];
        self::assertIsArray($violations);
        self::assertIsArray($violations[0]);
        self::assertSame('duration', $violations[0]['propertyPath']);
        self::assertSame('Must be positive', $violations[0]['title']);
    }

    public function testUnexpectedErrorsDoNotLeakDetails(): void
    {
        $client = $this->createFailingClient(new \RuntimeException('secret detail'));

        $client->request('GET', '/api/health');

        self::assertResponseStatusCodeSame(500);
        self::assertSame('Internal Server Error', $this->problem($client)['detail']);
        self::assertStringNotContainsString('secret detail', (string) $client->getResponse()->getContent());
    }

    public function testPathsOutsideTheApiKeepTheirFormat(): void
    {
        $client = self::createClient(['debug' => false]);

        $client->request('GET', '/apiary', server: ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Content-Type', 'text/html; charset=UTF-8');
    }

    private function createFailingClient(\Throwable $exception): KernelBrowser
    {
        $client = self::createClient(['debug' => false]);
        ExceptionThrower::$exception = $exception;

        return $client;
    }

    /**
     * @return array<mixed>
     */
    private function problem(KernelBrowser $client): array
    {
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $problem = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($problem);

        return $problem;
    }
}
