<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class TicketArchivingTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TASK = '/api/tickets/project/7001';

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2027-01-01 12:00:00');
        $this->signIn('anna');
        $this->send('PUT', self::TASK.'/entry');
    }

    public function testArchivesAfterTenDaysWithoutActivity(): void
    {
        $this->continueAt('2027-01-11 12:00:00');
        self::assertSame([7001], $this->getIds());

        $this->continueAt('2027-01-11 12:00:01');
        self::assertSame([], $this->getIds());
        self::assertSame([7001], $this->getIds(archived: true));
    }

    public function testOpeningTheTicketIsActivity(): void
    {
        $this->continueAt('2027-01-08 12:00:00');
        $this->get(self::TASK);

        $this->continueAt('2027-01-18 12:00:00');
        self::assertSame([7001], $this->getIds());
    }

    public function testOpeningAnArchivedTicketDoesNotRestoreIt(): void
    {
        $this->continueAt('2027-01-12 12:00:00');
        $this->getIds();

        self::assertTrue($this->get(self::TASK)['archived']);

        $archived = $this->get('/api/tickets?archived=1')['tickets'];
        self::assertStringStartsWith('2027-01-01T12:00:00', $archived[0]['lastActivityAt']);
    }

    public function testRestoredTicketStays(): void
    {
        $this->continueAt('2027-01-12 12:00:00');
        $this->getIds();

        $this->send('PATCH', self::TASK.'/entry', ['archived' => false]);

        self::assertSame([7001], $this->getIds());
    }

    public function testTicketWithWaitingFilesStaysAndIsMarked(): void
    {
        $this->upload(self::TASK.'/files');

        $this->continueAt('2027-02-01 12:00:00');
        $tickets = $this->get('/api/tickets')['tickets'];

        self::assertSame([true], array_column($tickets, 'hasWaitingFiles'));
    }

    public function testTicketWithUnpostedNoteStaysAndIsMarked(): void
    {
        $this->send('POST', self::TASK.'/notes', ['text' => 'Waiting']);
        $note = $this->json()['id'];

        $this->continueAt('2027-02-01 12:00:00');
        self::assertSame([true], array_column($this->get('/api/tickets')['tickets'], 'hasUnpostedNotes'));

        $this->send('POST', '/api/ticket-notes/'.$note.'/posting');
        self::assertSame([false], array_column($this->get('/api/tickets')['tickets'], 'hasUnpostedNotes'));

        // A posted note no longer keeps the ticket.
        $this->continueAt('2027-03-01 12:00:00');
        self::assertSame([], $this->getIds());
    }

    public function testDraftsStay(): void
    {
        $this->send('POST', '/api/ticket-drafts', ['title' => 'Login fails']);

        $this->continueAt('2027-02-01 12:00:00');

        self::assertCount(1, $this->get('/api/tickets')['drafts']);
    }

    public function testListsOfOthersStay(): void
    {
        $this->continueAt('2027-01-12 12:00:00', 'ben');
        $this->getIds();

        // Before the ticket of Anna was due.
        $this->continueAt('2027-01-02 12:00:00');
        self::assertSame([7001], $this->getIds());
    }

    /**
     * The session has expired by then.
     */
    private function continueAt(string $time, string $username = 'anna'): void
    {
        self::mockTime($time);
        $this->signIn($username);
    }

    /**
     * @return list<int>
     */
    private function getIds(bool $archived = false): array
    {
        return array_column($this->get('/api/tickets'.($archived ? '?archived=1' : ''))['tickets'], 'id');
    }
}
