<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Odoo;

use App\Exception\Odoo\OdooConfigurationException;
use App\Exception\Odoo\OdooMalformedKeyException;
use App\Service\Odoo\OdooClientFactory;
use App\Service\Odoo\OdooConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class OdooClientFactoryTest extends TestCase
{
    #[DataProvider('provideInvalidConfiguration')]
    public function testRejectsInvalidConfigurationWithoutRequest(string $url, string $apiKey, string $expectedMessage): void
    {
        $httpClient = new MockHttpClient();

        try {
            new OdooClientFactory($httpClient, new OdooConfiguration($url))->create($apiKey);
            self::fail('An exception was expected.');
        } catch (OdooConfigurationException|OdooMalformedKeyException $exception) {
            self::assertSame($expectedMessage, $exception->getMessage());
        }

        self::assertSame(0, $httpClient->getRequestsCount());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideInvalidConfiguration(): iterable
    {
        yield 'missing URL' => ['', 'key', 'ODOO_URL is not set.'];
        yield 'unencrypted URL' => ['http://odoo.test', 'key', 'ODOO_URL must be a valid URL that starts with https://.'];
        yield 'malformed URL' => ['https://', 'key', 'ODOO_URL must be a valid URL that starts with https://.'];
        yield 'missing key' => ['https://odoo.test', '', 'The Odoo API key is not set.'];
        yield 'key with line break' => ['https://odoo.test', "key\n", 'The Odoo API key contains invalid characters, e.g. a space or a line break.'];
    }
}
