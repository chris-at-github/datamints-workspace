<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class TicketDetailsTest extends ApiTestCase
{
    public function testShowsTaskWithSubtasksWithoutAddingIt(): void
    {
        $this->signIn('anna');

        self::assertSame([
            'type' => 'project',
            'id' => 7001,
            'number' => '7001',
            'title' => 'Build the checkout',
            'stage' => 'In progress',
            'group' => 'Shop Relaunch',
            'odooUrl' => 'https://odoo.test/odoo/project.task/7001',
            'parent' => null,
            'subtasks' => [['id' => 7010, 'number' => '7010', 'title' => 'Payment form', 'stage' => 'Backlog']],
            'added' => false,
            'archived' => false,
            'released' => false,
            'favorite' => false,
            'rawText' => null,
        ], $this->get('/api/tickets/project/7001'));
        self::assertSame([], $this->get('/api/tickets')['tickets']);
    }

    public function testSubtaskNamesItsParent(): void
    {
        $this->signIn('anna');

        $subtask = $this->get('/api/tickets/project/7010');

        self::assertSame(['id' => 7001, 'number' => '7001', 'title' => 'Build the checkout', 'stage' => null], $subtask['parent']);
        self::assertSame([], $subtask['subtasks']);
    }

    public function testShowsHelpdeskTicketWithItsNumberAndOwnState(): void
    {
        $this->signIn('anna');
        $this->send('PUT', '/api/tickets/helpdesk/100/entry');
        $this->send('PATCH', '/api/tickets/helpdesk/100/entry', ['archived' => true]);
        $this->send('PUT', '/api/ticket-finder/favorites/helpdesk/100');

        $ticket = $this->get('/api/tickets/helpdesk/100');

        self::assertSame('7001', $ticket['number']);
        self::assertSame('https://odoo.test/odoo/helpdesk.ticket/100', $ticket['odooUrl']);
        self::assertSame([true, true, true], [$ticket['added'], $ticket['archived'], $ticket['favorite']]);
    }

    public function testDescriptionsAreSafeAndSeparate(): void
    {
        $this->signIn('anna');

        self::assertSame(['html' => '<p>It <b>blinks</b>.</p>'], $this->get('/api/tickets/helpdesk/100/descriptions/public'));
        self::assertSame(['html' => ''], $this->get('/api/tickets/helpdesk/100/descriptions/internal'));
        self::assertSame(['html' => '<p>Checkout</p>'], $this->get('/api/tickets/project/7001/descriptions/public'));
        self::assertSame(['html' => '<p>Secret margin</p>'], $this->get('/api/tickets/project/7001/descriptions/internal'));
    }

    public function testConversationHasMessagesNotesAndAttachments(): void
    {
        $this->signIn('anna');

        self::assertSame([
            'messages' => [
                ['id' => 501, 'date' => '2026-12-22T10:00:00+00:00', 'author' => 'Ben Example', 'internal' => true, 'html' => '<p>Waiting for the bank.</p>', 'attachments' => [], 'editable' => false, 'byAssistant' => false],
                ['id' => 500, 'date' => '2026-12-22T09:00:00+00:00', 'author' => 'Kim Customer', 'internal' => false, 'html' => '<p>Any news?</p>', 'attachments' => ['screenshot.png'], 'editable' => false, 'byAssistant' => false],
            ],
            'attachments' => [['id' => 800, 'name' => 'screenshot.png', 'mimeType' => 'image/png', 'size' => 2048, 'url' => 'https://odoo.test/web/content/800?download=true', 'internal' => false]],
            'isTooLongForAi' => false,
        ], $this->get('/api/tickets/project/7001/conversation'));
        self::assertSame(['messages' => [], 'attachments' => [], 'isTooLongForAi' => false], $this->get('/api/tickets/helpdesk/100/conversation'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnreadableTickets(): iterable
    {
        yield 'unknown' => ['/api/tickets/project/999'];
        yield 'of another user' => ['/api/tickets/helpdesk/102'];
        yield 'description' => ['/api/tickets/helpdesk/102/descriptions/internal'];
        yield 'conversation' => ['/api/tickets/helpdesk/102/conversation'];
    }

    #[DataProvider('provideUnreadableTickets')]
    public function testUnreadableTicketIsNotFound(string $path): void
    {
        $this->signIn('anna');

        $this->send('GET', $path);

        $this->assertProblem(404, 'ticket_not_found');
    }
}
