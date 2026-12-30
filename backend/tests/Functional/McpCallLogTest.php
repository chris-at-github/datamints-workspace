<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class McpCallLogTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TASK = '/api/tickets/project/7001';
    // Has the number 7001, too.
    private const string HELPDESK = '/api/tickets/helpdesk/100';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2027-01-01 12:00:00');
        $this->signIn('anna');
        $this->token = $this->createToken();
    }

    public function testShowsAllCallsOfTheTicketWithTheirResult(): void
    {
        $this->callTool($this->token, 'read_ticket', ['number' => 'O-7001']);
        $this->callTool($this->token, 'request_ticket_release', ['number' => '7001']);
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
        $this->callTool($this->token, 'read_ticket', ['number' => '7001']);
        $this->odoo->reachable = false;
        $this->callTool($this->token, 'read_ticket', ['number' => '7001']);

        self::assertSame([
            ['read_ticket', 'odoo_unreachable'],
            ['read_ticket', 'ok'],
            ['request_ticket_release', 'pending'],
            ['read_ticket', 'ticket_not_released'],
        ], $this->getCalls(self::TASK));
    }

    public function testRefusedCallShowsAtBothTicketsWithTheNumber(): void
    {
        $this->send('PUT', self::HELPDESK.'/entry');
        $this->callTool($this->token, 'read_ticket', ['number' => '7001']);
        self::assertCount(1, $this->getCalls(self::TASK));
        self::assertCount(1, $this->getCalls(self::HELPDESK));

        $this->send('PATCH', self::HELPDESK.'/entry', ['released' => true]);
        $this->callTool($this->token, 'read_ticket', ['number' => '7001']);
        self::assertCount(1, $this->getCalls(self::TASK));
        self::assertCount(2, $this->getCalls(self::HELPDESK));
    }

    public function testOutlivesTheEntryAndIsDeletedAfterNinetyDays(): void
    {
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
        $this->callTool($this->token, 'read_ticket', ['number' => '7001']);
        $this->send('DELETE', self::TASK.'/entry');

        self::mockTime('2027-04-01 12:00:00');
        $this->signIn('anna');
        self::assertCount(1, $this->getCalls(self::TASK));

        self::mockTime('2027-04-01 12:00:01');
        self::assertSame([], $this->getCalls(self::TASK));
    }

    public function testCallsOfOthersStayHidden(): void
    {
        $this->callTool($this->token, 'read_ticket', ['number' => '7001']);

        $this->signIn('ben');

        self::assertSame([], $this->getCalls(self::TASK));
    }

    public function testAnyTextCanBeSentAsNumber(): void
    {
        $result = $this->callTool($this->token, 'read_ticket', ['number' => str_repeat('ü', 5000)]);

        self::assertStringContainsString('This is no ticket number.', $result['content'][0]['text']);
    }

    /**
     * @return list<array{string, string}>
     */
    private function getCalls(string $ticket): array
    {
        return array_map(static fn (array $call): array => [$call['tool'], $call['result']], array_values($this->get($ticket.'/mcp-calls')));
    }
}
