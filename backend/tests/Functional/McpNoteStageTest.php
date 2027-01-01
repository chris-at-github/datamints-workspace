<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class McpNoteStageTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TICKET = '/api/tickets/helpdesk/100';
    private const string NOTE_CALL = '/json/2/helpdesk.ticket/message_post';
    private const string STAGE_CALL = '/json/2/helpdesk.ticket/write';
    private const int NEW = 1;
    private const int IN_PROGRESS = 4;
    private const int ACCEPTANCE = 6;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2027-01-01 12:00:00');
        $this->signIn('anna');
        $this->token = $this->createToken();
        $this->send('PUT', self::TICKET.'/entry', ['released' => true]);
    }

    public function testTicketNamesItsStages(): void
    {
        $text = $this->callTool($this->token, 'read_ticket', ['number' => '7001'])['content'][0]['text'];

        self::assertStringContainsString("- Stage: New\n- Stages for post_note (seenStage 1): 4 🔵 In Bearbeitung, 5 Warten auf Kundeninfo, 6 Zur Abnahme\n", $text);
    }

    public function testStageOnlyChangesIfItIsPassed(): void
    {
        self::assertSame(['message'], array_keys($this->post('Checked')['structuredContent']));
        self::assertSame(0, $this->countCalls(self::STAGE_CALL));

        $answer = $this->post('Done', self::ACCEPTANCE)['structuredContent'];

        self::assertSame(['Zur Abnahme', true], [$answer['stage'], $answer['stageChanged']]);
        self::assertArrayNotHasKey('hint', $answer);
        self::assertSame('Zur Abnahme', $this->get(self::TICKET)['stage']);
        self::assertSame(90, $this->odoo->records->writes[0][2]['completion_percentage']);
        self::assertSame(['post_note', 'ok', ['stage']], $this->getLastCall());
    }

    public function testNeedsTheStageTheAssistantHasSeen(): void
    {
        $this->assertToolError('Pass stage and seenStage together.', $this->callTool($this->token, 'post_note', ['number' => '7001', 'text' => 'Done', 'stage' => self::ACCEPTANCE]));
        self::assertSame(0, $this->countCalls(self::NOTE_CALL));
    }

    public function testUnavailableStageStopsTheNote(): void
    {
        // One is closed, the other belongs to a project.
        foreach ([2, 10] as $stage) {
            $this->assertToolError('The ticket cannot go to stage '.$stage, $this->post('Done', $stage));
        }

        self::assertSame(0, $this->countCalls(self::NOTE_CALL));
    }

    public function testStageOfAColleagueStays(): void
    {
        $answer = $this->post('Done', self::ACCEPTANCE, self::IN_PROGRESS)['structuredContent'];

        self::assertSame(['New', false], [$answer['stage'], $answer['stageChanged']]);
        self::assertStringContainsString('Somebody else changed the stage', $answer['hint']);
        self::assertSame(1, $this->countCalls(self::NOTE_CALL));
        self::assertSame([], $this->odoo->records->writes);
        self::assertSame(['post_note', 'ok', []], $this->getLastCall());
    }

    public function testFailedChangeIsReportedAndNotTriedAgain(): void
    {
        $this->odoo->errors[self::STAGE_CALL] = [403, '{"message":"Not you."}'];
        $answer = $this->post('Done', self::ACCEPTANCE)['structuredContent'];
        self::assertSame(['New', false], [$answer['stage'], $answer['stageChanged']]);
        self::assertStringContainsString('The note is posted', $answer['hint']);
        $this->odoo->errors = [];

        // Also the repeated call tells the truth.
        self::assertSame($answer, $this->post('Done', self::ACCEPTANCE)['structuredContent']);
        self::assertSame(1, $this->countCalls(self::NOTE_CALL));
        self::assertSame([], $this->odoo->records->writes);
    }

    public function testSameNoteWithAnotherStageIsRefused(): void
    {
        $first = $this->post('Done', self::ACCEPTANCE)['structuredContent'];

        $this->assertToolError('but with another stage or none', $this->post('Done', self::IN_PROGRESS));
        $this->assertToolError('but with another stage or none', $this->post('Done'));
        self::assertSame($first, $this->post('Done', self::ACCEPTANCE)['structuredContent']);
        self::assertSame(1, $this->countCalls(self::NOTE_CALL));
        self::assertCount(1, $this->odoo->records->writes);
    }

    public function testStageSurvivesALostAnswer(): void
    {
        $this->odoo->losesNoteAnswer = true;
        $this->assertToolError('Send exactly the same text again', $this->post('Done', self::ACCEPTANCE));
        self::assertSame([], $this->odoo->records->writes);
        $this->odoo->losesNoteAnswer = false;
        self::mockTime('2027-01-01 12:02:00');

        $answer = $this->post('Done', self::ACCEPTANCE)['structuredContent'];

        self::assertSame(['Zur Abnahme', true], [$answer['stage'], $answer['stageChanged']]);
        self::assertSame(1, $this->countCalls(self::NOTE_CALL));
    }

    /**
     * @return array<mixed>
     */
    private function post(string $text, ?int $stage = null, int $seen = self::NEW): array
    {
        return $this->callTool($this->token, 'post_note', ['number' => '7001', 'text' => $text, ...(null === $stage ? [] : ['stage' => $stage, 'seenStage' => $seen])]);
    }

    private function countCalls(string $path): int
    {
        return \count(array_keys($this->odoo->requestedPaths, $path, true));
    }

    /**
     * @return array{string, string, list<string>}
     */
    private function getLastCall(): array
    {
        $call = $this->get(self::TICKET.'/mcp-calls')[0];

        return [$call['tool'], $call['result'], $call['details']];
    }
}
