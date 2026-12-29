<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ApiDocTest extends WebTestCase
{
    public function testDocumentationDescribesTheEndpoints(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/doc.json');

        self::assertResponseIsSuccessful();
        $documentation = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($documentation);
        self::assertIsArray($documentation['paths']);
        self::assertEqualsCanonicalizing(
            ['/api/health', '/api/login', '/api/logout', '/api/me', '/api/me/odoo-key', '/api/odoo/status'],
            array_keys($documentation['paths']),
        );
    }

    public function testDocumentationPageIsHtml(): void
    {
        self::createClient()->request('GET', '/api/doc');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('title', 'Datamints Workspace API');
    }
}
