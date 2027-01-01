<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class TicketReleaseTest extends ApiTestCase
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

    public function testReleasesWhenAddingOnlyIfAskedTo(): void
    {
        $this->send('PUT', self::HELPDESK.'/entry');
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);

        self::assertSame(['Build the checkout'], $this->getReleased());
        self::assertSame([7001 => true, 100 => false], $this->getListedReleases());
        self::assertTrue($this->get(self::TASK)['released']);
    }

    public function testSwitchTakesEffectAtOnce(): void
    {
        $this->send('PUT', self::TASK.'/entry');
        self::assertTrue($this->callTool($this->token, 'read_ticket', ['number' => '7001'])['isError']);

        $this->send('PATCH', self::TASK.'/entry', ['released' => true]);
        self::assertResponseStatusCodeSame(204);
        self::assertFalse($this->callTool($this->token, 'read_ticket', ['number' => '7001'])['isError']);

        $this->send('PATCH', self::TASK.'/entry', ['released' => false]);
        self::assertTrue($this->callTool($this->token, 'read_ticket', ['number' => '7001'])['isError']);
        self::assertSame([], $this->getReleased());
    }

    public function testArchivingEndsTheReleaseForGood(): void
    {
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
        $this->send('PATCH', self::TASK.'/entry', ['archived' => true]);
        self::assertSame([], $this->getReleased());

        $this->send('PATCH', self::TASK.'/entry', ['released' => true]);
        $this->assertProblem(409, 'ticket_archived');

        $this->send('PATCH', self::TASK.'/entry', ['archived' => false]);
        self::assertSame([], $this->getReleased());

        // Adding it once more with the finder.
        $this->send('PATCH', self::TASK.'/entry', ['archived' => true]);
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
        self::assertSame(['Build the checkout'], $this->getReleased());
    }

    public function testAutomaticArchivingEndsTheRelease(): void
    {
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
        self::mockTime('2027-01-12 12:00:00');
        $this->signIn('anna');
        $this->get('/api/tickets');

        self::assertSame([], $this->getReleased());
    }

    public function testRemovingEndsTheRelease(): void
    {
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
        $this->send('DELETE', self::TASK.'/entry');
        $this->send('PUT', self::TASK.'/entry');

        self::assertSame([], $this->getReleased());
        $this->send('DELETE', self::TASK.'/entry');
        $this->send('PATCH', self::TASK.'/entry', ['released' => true]);
        $this->assertProblem(404, 'ticket_not_in_list');
    }

    public function testReleaseIsOnlyForTheOwnClaude(): void
    {
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
        $this->signIn('ben');
        $this->send('PUT', self::TASK.'/entry');
        $token = $this->createToken();

        self::assertSame([], $this->getReleased($token));
        self::assertTrue($this->callTool($token, 'read_ticket', ['number' => '7001'])['isError']);
        self::assertFalse($this->get(self::TASK)['released']);
    }

    #[DataProvider('provideNumbers')]
    public function testFindsTheTicketByItsNumberAsWritten(string $number, ?string $error): void
    {
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);

        $result = $this->callTool($this->token, 'read_ticket', ['number' => $number]);

        self::assertSame(null !== $error, $result['isError']);
        self::assertStringContainsString($error ?? 'Build the checkout', $result['content'][0]['text']);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function provideNumbers(): iterable
    {
        yield 'digits' => ['7001', null];
        yield 'prefix' => ['O-7001', null];
        yield 'hash and spaces' => [' #7001 ', null];
        yield 'not released' => ['7010', 'has not released ticket 7010'];
        yield 'unknown' => ['999999', 'has not released ticket 999999'];
        yield 'no number' => ['checkout', 'This is no ticket number.'];
    }

    public function testAsksForTheTypeIfTwoReleasedTicketsShareTheNumber(): void
    {
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
        $this->send('PUT', self::HELPDESK.'/entry', ['released' => true]);

        self::assertStringContainsString('Name the type.', $this->callTool($this->token, 'read_ticket', ['number' => '7001'])['content'][0]['text']);
        self::assertStringContainsString('Printer is offline', $this->callTool($this->token, 'read_ticket', ['number' => '7001', 'type' => 'helpdesk'])['content'][0]['text']);
    }

    public function testDraftReleasesItsTicketUnlessSwitchedOff(): void
    {
        foreach (['Released' => true, 'Kept' => false] as $title => $released) {
            $this->send('POST', '/api/ticket-drafts', ['title' => $title]);
            $draft = $this->json();
            self::assertTrue($draft['releaseTicket']);

            $this->sendToDraft('PATCH', '/api/ticket-drafts/'.$draft['id'], '', ['target' => ['type' => 'helpdesk', 'id' => 5], 'releaseTicket' => $released]);
            self::assertSame($released, $this->json()['releaseTicket']);
            $this->sendToDraft('POST', '/api/ticket-drafts/'.$draft['id'], '/ticket');
            self::assertResponseIsSuccessful();
        }

        self::assertSame(['Released'], $this->getReleased());
    }

    public function testLinkedDraftReleasesItsTicket(): void
    {
        $this->send('POST', '/api/ticket-drafts', ['title' => 'Something']);
        $draft = '/api/ticket-drafts/'.$this->json()['id'];
        $this->sendToDraft('PATCH', $draft, '', ['target' => ['type' => 'helpdesk', 'id' => 5]]);
        $this->odoo->losesCreateAnswer = true;
        $this->sendToDraft('POST', $draft, '/ticket');
        $this->odoo->losesCreateAnswer = false;
        self::assertSame([], $this->getReleased());

        $this->send('PUT', $draft.'/ticket', ['id' => $this->get($draft.'/matches')[0]['id']]);

        self::assertSame(['Something'], $this->getReleased());
    }

    /**
     * @return list<string>
     */
    private function getReleased(?string $token = null): array
    {
        return array_column($this->callTool($token ?? $this->token, 'list_released_tickets')['structuredContent']['tickets'], 'title');
    }

    /**
     * @return array<int, bool>
     */
    private function getListedReleases(): array
    {
        return array_column($this->get('/api/tickets')['tickets'], 'released', 'id');
    }
}
