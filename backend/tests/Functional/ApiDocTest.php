<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ApiDocTest extends WebTestCase
{
    private const array TICKET_PATHS = [
        '/api/notifications',
        '/api/release-requests/{id}/release',
        '/api/release-requests/{id}/rejection',
        '/api/tickets',
        '/api/tickets/{type}/{id}',
        '/api/tickets/{type}/{id}/entry',
        '/api/tickets/{type}/{id}/descriptions/{field}',
        '/api/tickets/{type}/{id}/conversation',
        '/api/tickets/{type}/{id}/customer-message',
        '/api/tickets/{type}/{id}/customer-message/suggestion',
        '/api/tickets/{type}/{id}/files',
        '/api/tickets/{type}/{id}/mcp-calls',
        '/api/tickets/{type}/{id}/messages/{message}/text',
        '/api/tickets/{type}/{id}/notes',
        '/api/tickets/{type}/{id}/notes/suggestion',
        '/api/tickets/{type}/{id}/revisions',
        '/api/tickets/{type}/{id}/revisions/{revision}/restoration',
        '/api/tickets/{type}/{id}/suggestion',
        '/api/tickets/{type}/{id}/texts',
        '/api/tickets/{type}/{id}/files/transfer',
        '/api/file-uploads/{token}',
        '/api/ticket-drafts',
        '/api/ticket-drafts/preview',
        '/api/ticket-drafts/{id}',
        '/api/ticket-drafts/{id}/files',
        '/api/ticket-drafts/{id}/lock',
        '/api/ticket-drafts/{id}/matches',
        '/api/ticket-drafts/{id}/mcp-calls',
        '/api/ticket-drafts/{id}/preparation',
        '/api/ticket-drafts/{id}/ticket',
        '/api/customer-messages/preview',
        '/api/customer-messages/{message}', '/api/customer-messages/{message}/assistant-change',
        '/api/customer-messages/{message}/check',
        '/api/customer-messages/{message}/files',
        '/api/customer-messages/{message}/sending',
        '/api/ticket-files/{id}',
        '/api/ticket-notes/{note}',
        '/api/ticket-notes/{note}/files',
        '/api/ticket-notes/{note}/posting',
        '/api/ticket-finder/favorites',
        '/api/ticket-finder/favorites/{type}/{id}',
        '/api/ticket-finder/recently-worked',
        '/api/ticket-finder/number/{number}',
        '/api/ticket-finder/groups/{type}',
        '/api/ticket-finder/groups/{type}/search',
        '/api/ticket-finder/groups/{type}/{id}/tickets',
        '/api/ticket-finder/groups/{type}/{id}/pin',
    ];

    public function testDocumentationDescribesTheEndpoints(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/doc.json');

        self::assertResponseIsSuccessful();
        $documentation = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($documentation);
        self::assertIsArray($documentation['paths']);
        self::assertEqualsCanonicalizing(
            ['/api/health', '/api/login', '/api/logout', '/api/me', '/api/me/mcp-token', '/api/me/odoo-key', '/api/odoo/status', ...self::TICKET_PATHS],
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
