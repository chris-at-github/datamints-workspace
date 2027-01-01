<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CustomerMessageTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TASK = '/api/tickets/project/7001';

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2026-12-30 12:00:00');
        $this->signIn('anna');
        $this->send('PUT', self::TASK.'/entry');
    }

    public function testDraftStaysInTheWorkspace(): void
    {
        self::assertNull($this->get(self::TASK.'/customer-message')['message']);
        $this->odoo->requestedPaths = [];

        $message = $this->create(' Hallo **Kim** ', 'acceptance');
        $this->upload($message.'/files');
        $this->send('PUT', $message, ['version' => 1, 'text' => 'Hallo Kim', 'attachmentIds' => [800, 800], 'proposedStage' => 'waiting']);

        self::assertResponseIsSuccessful();
        $draft = $this->get(self::TASK.'/customer-message')['message'];
        self::assertSame(['Hallo Kim', 2, [800], 'waiting', 'waiting', null], [$draft['text'], $draft['version'], $draft['attachmentIds'], $draft['proposedStage'], $draft['state'], $draft['checkableAt']]);
        self::assertSame(['notes.txt'], array_column($draft['files'], 'name'));
        self::assertSame([], $this->odoo->requestedPaths);
    }

    #[DataProvider('provideTickets')]
    public function testOneDraftPerTicket(string $ticket): void
    {
        $this->send('PUT', $ticket.'/entry');
        $this->create(ticket: $ticket);

        $this->send('POST', $ticket.'/customer-message', ['text' => 'Another']);

        $this->assertProblem(409, 'message_exists');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTickets(): iterable
    {
        yield 'helpdesk ticket' => ['/api/tickets/helpdesk/100'];
        yield 'task' => [self::TASK];
        yield 'subtask' => ['/api/tickets/project/7010'];
    }

    public function testRefusesOutdatedVersions(): void
    {
        $message = $this->create();
        $this->change($message, 1, 'First');
        self::assertResponseIsSuccessful();

        $this->change($message, 1, 'Second');
        $this->assertProblem(409, 'message_outdated');
        $this->send('DELETE', $message.'?version=1');
        $this->assertProblem(409, 'message_outdated');
        self::assertSame('First', $this->get(self::TASK.'/customer-message')['message']['text']);
    }

    public function testDiscardsADraftWithItsFiles(): void
    {
        $message = $this->create();
        $this->upload($message.'/files');

        $this->send('DELETE', $message.'?version=1');

        self::assertResponseStatusCodeSame(204);
        self::assertNull($this->get(self::TASK.'/customer-message')['message']);
        self::assertSame([], $this->getStoredFiles());
        $this->create();
    }

    public function testFilesCanBeRemoved(): void
    {
        $message = $this->create();
        $this->upload($message.'/files');
        $id = $this->json()['id'];
        // They belong to the message and are not transferred on their own.
        self::assertSame([], $this->get(self::TASK.'/files'));

        $this->send('DELETE', '/api/ticket-files/'.$id);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->get(self::TASK.'/customer-message')['message']['files']);
    }

    public function testNamesFormattingThatIsNotPossible(): void
    {
        $this->send('POST', self::TASK.'/customer-message', ['text' => "# Title\n\nText with `code`"]);
        $this->assertProblem(422, 'message_format');
        self::assertSame('A message cannot have: headings, code.', $this->json()['detail']);

        $message = $this->create();
        $this->change($message, 1, '> Quote');
        $this->assertProblem(422, 'message_format');
        self::assertSame('Text', $this->get(self::TASK.'/customer-message')['message']['text']);
    }

    public function testPreviewShowsTheTextAndItsProblems(): void
    {
        $this->send('POST', '/api/customer-messages/preview', ['markdown' => 'Hallo *Kim* <script>alert(1)</script>']);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<em>Kim</em>', $this->json()['html']);
        self::assertStringNotContainsString('<script', $this->json()['html']);
        self::assertSame(['HTML'], $this->json()['forbidden']);

        $this->send('POST', '/api/customer-messages/preview', ['markdown' => '']);
        self::assertSame(['html' => '', 'forbidden' => []], $this->json());
    }

    public function testBelongsToItsUser(): void
    {
        $message = $this->create();
        $this->signIn('ben');
        $this->send('PUT', self::TASK.'/entry');

        self::assertNull($this->get(self::TASK.'/customer-message')['message']);
        $this->change($message, 1, 'Changed');
        $this->assertProblem(404, 'message_not_found');
        $this->send('DELETE', $message.'?version=1');
        $this->assertProblem(404, 'message_not_found');
        $this->upload($message.'/files');
        $this->assertProblem(404, 'message_not_found');
        $this->send('GET', $message.'/sending');
        $this->assertProblem(404, 'message_not_found');
        $this->send('POST', $message.'/sending', ['state' => '', 'stage' => null]);
        $this->assertProblem(404, 'message_not_found');
        $this->send('POST', $message.'/check');
        $this->assertProblem(404, 'message_not_found');
    }

    public function testArchivedTicketIsReadOnly(): void
    {
        $message = $this->create();
        $this->send('PATCH', self::TASK.'/entry', ['archived' => true]);

        $this->change($message, 1, 'Changed');
        $this->assertProblem(409, 'ticket_archived');
        $this->send('GET', $message.'/sending');
        $this->assertProblem(409, 'ticket_archived');
        $this->send('POST', $message.'/sending', ['state' => '', 'stage' => null]);
        $this->assertProblem(409, 'ticket_archived');
        self::assertSame('Text', $this->get(self::TASK.'/customer-message')['message']['text']);
    }

    public function testListShowsTheDraftAndKeepsTheTicket(): void
    {
        self::assertNull($this->get('/api/tickets')['tickets'][0]['customerMessage']);
        $message = $this->create();
        self::mockTime('2027-01-30 12:00:00');
        $this->signIn('anna');
        self::assertSame(['waiting'], array_column($this->get('/api/tickets')['tickets'], 'customerMessage'));

        $this->send('DELETE', $message.'?version=1');

        self::assertSame([], $this->get('/api/tickets')['tickets']);
    }

    public function testSuggestionIsNotStored(): void
    {
        $this->send('PUT', '/api/tickets/helpdesk/100/entry');
        $this->ai->answer['stage'] = 'waiting';

        $this->send('POST', '/api/tickets/helpdesk/100/customer-message/suggestion', ['text' => 'done', 'files' => ['report.pdf']]);

        self::assertResponseIsSuccessful();
        self::assertSame(['text' => 'Hallo Kim, it is done.', 'contradiction' => '', 'feedback' => 'The deadline is missing.', 'proposedStage' => 'waiting'], $this->json());
        self::assertStringContainsString("<absender>\nAnna Example\n", $this->ai->inputs[0]);
        self::assertStringContainsString("<dateien>\n- report.pdf\n", $this->ai->inputs[0]);
        self::assertStringContainsString("<phase>\nNew\n", $this->ai->inputs[0]);
        self::assertStringContainsString("- `waiting`: Warten auf Kundeninfo\n", $this->ai->inputs[0]);
        self::assertNull($this->get('/api/tickets/helpdesk/100/customer-message')['message']);
    }

    public function testDropsAProposalTheTicketCannotFollow(): void
    {
        $this->ai->answer['stage'] = 'acceptance';

        $this->send('POST', self::TASK.'/customer-message/suggestion', ['text' => 'done']);

        self::assertNull($this->json()['proposedStage']);
        // Internal information is marked as such.
        self::assertStringContainsString("<interne_beschreibung>\nSecret margin\n", $this->ai->inputs[0]);
        self::assertStringContainsString('Interne Notiz, für den Kunden nicht sichtbar, Ben Example', $this->ai->inputs[0]);
    }

    public function testOnlyTicketsOfTheList(): void
    {
        foreach (['', '/suggestion'] as $suffix) {
            $this->send('POST', '/api/tickets/helpdesk/100/customer-message'.$suffix, ['text' => 'Text']);
            $this->assertProblem(404, 'ticket_not_in_list');
        }
    }

    /**
     * @return string the path of the message
     */
    private function create(string $text = 'Text', ?string $stage = null, string $ticket = self::TASK): string
    {
        $this->send('POST', $ticket.'/customer-message', ['text' => $text, 'proposedStage' => $stage]);
        self::assertResponseStatusCodeSame(201);

        return '/api/customer-messages/'.$this->json()['id'];
    }

    private function change(string $message, int $version, string $text): void
    {
        $this->send('PUT', $message, ['version' => $version, 'text' => $text, 'attachmentIds' => []]);
    }
}
