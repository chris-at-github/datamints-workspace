<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class TicketListTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-03 10:00:00');
    }

    public function testListHasOwnTicketsWithTheLatestActivityFirst(): void
    {
        $this->signIn('anna');
        $this->add('helpdesk/100');
        $this->setActivity(100, '2026-12-01 10:00:00');
        $this->add('project/7001');

        $list = $this->get('/api/tickets');

        self::assertNull($list['refreshError']);
        self::assertSame(['Build the checkout', 'Printer is offline'], array_column($list['tickets'], 'title'));
        $ticket = $list['tickets'][1];
        self::assertStringStartsWith('2026-12-01T10:00:00', $ticket['lastActivityAt']);
        unset($ticket['lastActivityAt']);
        self::assertSame(['type' => 'helpdesk', 'id' => 100, 'number' => '7001', 'title' => 'Printer is offline', 'stage' => 'New', 'group' => 'Support Alpha', 'odooUrl' => 'https://odoo.test/odoo/helpdesk.ticket/100', 'available' => true, 'hasWaitingFiles' => false, 'hasUnpostedNotes' => false, 'customerMessage' => null, 'released' => false], $ticket);

        $this->signIn('ben');
        self::assertSame([], $this->get('/api/tickets')['tickets']);
    }

    public function testAddingTwiceKeepsOneEntryAndItsPlace(): void
    {
        $this->signIn('anna');
        $this->add('helpdesk/100');
        $this->setActivity(100, '2026-12-01 10:00:00');
        $this->add('project/7001');
        $this->add('helpdesk/100');

        self::assertSame(['Build the checkout', 'Printer is offline'], array_column($this->get('/api/tickets')['tickets'], 'title'));
    }

    public function testListTakesOverChangesFromOdoo(): void
    {
        $this->signIn('anna');
        $this->add('project/7001');
        $this->odoo->records->models['project.task'][0]['name'] = 'Renamed';
        $this->odoo->records->models['project.task'][0]['stage_id'] = [12, 'Done'];

        $ticket = $this->get('/api/tickets')['tickets'][0];

        self::assertSame('Renamed', $ticket['title']);
        self::assertSame('Done', $ticket['stage']);
    }

    public function testShowsLastKnownValuesWithTheReasonIfOdooFails(): void
    {
        $this->signIn('anna');
        $this->add('project/7001');

        $this->odoo->reachable = false;
        $list = $this->get('/api/tickets');
        self::assertSame('odoo_unreachable', $list['refreshError']);
        self::assertSame('Build the checkout', $list['tickets'][0]['title']);
        self::assertTrue($list['tickets'][0]['available']);

        $this->odoo->reachable = true;
        $this->odoo->acceptsKeys = false;
        self::assertSame('odoo_key_rejected', $this->get('/api/tickets')['refreshError']);
    }

    public function testTicketOdooNoLongerReturnsStaysInTheList(): void
    {
        $this->signIn('anna');
        $this->add('helpdesk/100');
        $this->add('project/7001');
        // Archived in Odoo, but still readable.
        $this->odoo->records->models['project.task'][0]['active'] = false;
        $this->odoo->records->models['helpdesk.ticket'][0]['_readers'] = [];

        $tickets = $this->get('/api/tickets')['tickets'];

        self::assertSame([7001 => true, 100 => false], array_column($tickets, 'available', 'id'));
    }

    public function testArchivesAndRestores(): void
    {
        $this->signIn('anna');
        $this->add('helpdesk/100');
        $this->setActivity(100, '2026-12-01 10:00:00');
        $this->add('project/7001');
        $this->setActivity(7001, '2026-12-02 10:00:00');

        $this->send('PATCH', '/api/tickets/helpdesk/100/entry', ['archived' => true]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([7001], array_column($this->get('/api/tickets')['tickets'], 'id'));
        self::assertSame([100], array_column($this->get('/api/tickets?archived=1')['tickets'], 'id'));

        $this->send('PATCH', '/api/tickets/helpdesk/100/entry', ['archived' => false]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->get('/api/tickets?archived=1')['tickets']);
        // Restoring is an activity.
        self::assertSame([100, 7001], array_column($this->get('/api/tickets')['tickets'], 'id'));
    }

    public function testAddingAnArchivedTicketRestoresIt(): void
    {
        $this->signIn('anna');
        $this->add('helpdesk/100');
        $this->send('PATCH', '/api/tickets/helpdesk/100/entry', ['archived' => true]);

        $this->add('helpdesk/100');

        self::assertSame([100], array_column($this->get('/api/tickets')['tickets'], 'id'));
    }

    public function testRemovesOnlyTheOwnEntry(): void
    {
        $this->signIn('ben');
        $this->add('project/7001');
        $this->signIn('anna');
        $this->add('project/7001');

        $this->send('DELETE', '/api/tickets/project/7001/entry');
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->get('/api/tickets')['tickets']);
        $this->send('PATCH', '/api/tickets/project/7001/entry', ['archived' => true]);
        $this->assertProblem(404, 'ticket_not_in_list');

        $this->signIn('ben');
        self::assertCount(1, $this->get('/api/tickets')['tickets']);
    }

    public function testFinderShowsWhichTicketsAreAdded(): void
    {
        $this->signIn('anna');
        $this->add('helpdesk/100');

        self::assertSame([false, true], array_column($this->get('/api/ticket-finder/number/7001'), 'added'));
    }

    public function testUnreadableTicketCannotBeAdded(): void
    {
        $this->signIn('anna');

        $this->send('PUT', '/api/tickets/helpdesk/102/entry');

        $this->assertProblem(404, 'ticket_not_found');
        self::assertSame([], $this->get('/api/tickets')['tickets']);
    }

    public function testNothingIsWrittenToOdoo(): void
    {
        $this->signIn('anna');
        $this->odoo->requestedPaths = [];
        $this->add('project/7001');
        $this->get('/api/tickets');
        $this->send('PATCH', '/api/tickets/project/7001/entry', ['archived' => true]);
        $this->send('DELETE', '/api/tickets/project/7001/entry');

        self::assertSame(['/json/2/project.task/search_read', '/json/2/res.users/context_get'], array_values(array_unique(self::sorted($this->odoo->requestedPaths))));
    }

    public function testListNeedsLogin(): void
    {
        $this->send('GET', '/api/tickets');

        $this->assertProblem(401, 'not_authenticated');
    }

    private function add(string $ticket): void
    {
        $this->send('PUT', '/api/tickets/'.$ticket.'/entry');
        self::assertResponseStatusCodeSame(204);
    }

    private function setActivity(int $odooId, string $date): void
    {
        self::getContainer()->get(Connection::class)->executeStatement(
            'UPDATE ticket_entry SET last_activity_at = ? WHERE ticket_id = (SELECT id FROM odoo_ticket WHERE odoo_id = ?)',
            [$date, $odooId],
        );
        self::getContainer()->get('doctrine')->getManager()->clear();
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
