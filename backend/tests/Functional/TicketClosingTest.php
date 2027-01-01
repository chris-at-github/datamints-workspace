<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class TicketClosingTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string TASK = '/api/tickets/project/7001';
    private const string TICKET = '/api/tickets/helpdesk/100';
    private const int DONE = 15;
    private const int IN_PROGRESS = 16;
    private const int HELPDESK_DONE = 7;

    protected function setUp(): void
    {
        parent::setUp();
        $this->odoo->records->models['project.task.type'][] = ['id' => self::IN_PROGRESS, 'name' => 'In Bearbeitung', 'project_ids' => [40], 'sequence' => 6, 'mail_template_id' => false];
        $this->odoo->records->models['project.task.type'][] = ['id' => self::DONE, 'name' => 'Erledigt', 'project_ids' => [40], 'sequence' => 7, 'mail_template_id' => false];
        $this->odoo->records->models['helpdesk.stage'][] = ['id' => self::HELPDESK_DONE, 'name' => 'Erledigt', 'team_ids' => [5], 'sequence' => 7, 'template_id' => false, 'fold' => true];
        $this->signIn('anna');
        $this->send('PUT', self::TASK.'/entry', ['released' => true]);
    }

    public function testNoteClosesTheTaskAndOpensItAgain(): void
    {
        $this->ai->answer['stage'] = 'done';
        $stage = $this->suggestNote();
        self::assertSame([self::DONE, self::DONE, 1, false], [$stage['proposed'], $stage['closing'], $stage['openSubtasks'], $stage['isClosed']]);

        $this->postNote(self::DONE, 10);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('Erledigt', $this->get(self::TASK)['stage']);
        self::assertSame(['stage_id', 'completion_percentage'], array_keys($this->odoo->records->writes[0][2]));
        self::assertSame(100, $this->odoo->records->writes[0][2]['completion_percentage']);
        // It stays in the list and released.
        self::assertSame([false, true], [$this->get(self::TASK)['archived'], $this->get(self::TASK)['released']]);

        $this->ai->answer['stage'] = 'in_progress';
        $stage = $this->suggestNote();
        self::assertSame([[self::IN_PROGRESS], self::IN_PROGRESS, null, true], [array_column($stage['options'], 'id'), $stage['proposed'], $stage['closing'], $stage['isClosed']]);

        $this->postNote(self::IN_PROGRESS, self::DONE);
        self::assertSame('In Bearbeitung', $this->get(self::TASK)['stage']);
        self::assertSame(['stage_id'], array_keys($this->odoo->records->writes[1][2]));
    }

    public function testClosedTaskIsNotClosedAgain(): void
    {
        $this->odoo->records->models['project.task'][0]['stage_id'] = [self::DONE, 'Erledigt'];
        $this->ai->answer['stage'] = 'done';

        self::assertSame([], $this->suggestNote());
    }

    public function testClosesOnceAfterALostAnswer(): void
    {
        self::mockTime('2027-01-01 12:00:00');
        $this->odoo->losesNoteAnswer = true;
        $token = $this->createToken();
        $arguments = ['number' => '7001', 'text' => 'Done', 'stage' => self::DONE, 'seenStage' => 10];
        $this->callTool($token, 'post_note', $arguments);
        self::assertNotContains('/json/2/project.task/write', $this->odoo->requestedPaths);
        $this->odoo->losesNoteAnswer = false;
        self::mockTime('2027-01-01 12:02:00');

        self::assertSame('Erledigt', $this->callTool($token, 'post_note', $arguments)['structuredContent']['stage']);
        self::assertCount(1, $this->odoo->records->writes);
        self::assertCount(1, array_keys($this->odoo->requestedPaths, '/json/2/project.task/message_post', true));
    }

    public function testStageOfAColleagueStays(): void
    {
        $this->postNote(self::DONE, 11);

        self::assertSame(['stageProblem' => 'changed_meanwhile'], $this->json());
        self::assertSame('In progress', $this->get(self::TASK)['stage']);
    }

    public function testMessageClosesTheTicket(): void
    {
        $this->send('PUT', self::TICKET.'/entry');
        $this->ai->answer['stage'] = 'done';
        $this->send('POST', self::TICKET.'/customer-message/suggestion', ['text' => 'fertig', 'instruction' => '', 'files' => []]);
        self::assertSame('done', $this->json()['proposedStage']);
        $this->send('POST', self::TICKET.'/customer-message', ['text' => 'Fertig', 'proposedStage' => 'done']);
        self::assertResponseIsSuccessful();
        $path = '/api/customer-messages/'.$this->json()['id'].'/sending';
        $sending = $this->get($path);
        self::assertSame([self::HELPDESK_DONE, self::HELPDESK_DONE, 0], [$sending['stage']['proposed'], $sending['stage']['closing'], $sending['stage']['openSubtasks']]);

        $this->send('POST', $path, ['state' => $sending['state'], 'stage' => self::HELPDESK_DONE]);

        self::assertSame(['sent' => true, 'stageProblem' => null], $this->json());
        self::assertSame('Erledigt', $this->get(self::TICKET)['stage']);
    }

    public function testCountsOnlyOpenSubtasks(): void
    {
        $this->ai->answer['stage'] = 'done';
        $subtask = $this->odoo->records->models['project.task'][1];
        $this->odoo->records->models['project.task.type'][] = ['id' => 50, 'name' => 'Live', 'project_ids' => [41], 'sequence' => 1, 'fold' => true];
        $this->odoo->records->models['project.task.type'][] = ['id' => 51, 'name' => 'Storniert', 'project_ids' => [41], 'sequence' => 2];
        $this->odoo->records->models['project.task.type'][] = ['id' => 52, 'name' => 'Open', 'project_ids' => [41], 'sequence' => 3];

        foreach ([[7020, [50, 'Live']], [7021, [51, 'Storniert']], [7022, [52, 'Open']], [7023, false]] as [$id, $stage]) {
            $this->odoo->records->models['project.task'][] = [...$subtask, 'id' => $id, 'stage_id' => $stage];
        }

        // The one in the backlog, one of another project and one without a stage.
        self::assertSame(3, $this->suggestNote()['openSubtasks']);
    }

    public function testUnreadableSubtasksAreNoReasonToStop(): void
    {
        $this->ai->answer['stage'] = 'done';
        $calls = 0;
        $this->odoo->onRequest = function (string $path) use (&$calls): void {
            // The second one asks for the stages of the subtasks.
            if ('/json/2/project.task.type/search_read' === $path && 2 === ++$calls) {
                $this->odoo->errors[$path] = [403, '{"message":"Not you."}'];
            }
        };

        $stage = $this->suggestNote();

        self::assertSame([self::DONE, null], [$stage['closing'], $stage['openSubtasks']]);
    }

    public function testAssistantClosesAndReopensOnlyWithItsOwnLine(): void
    {
        $token = $this->createToken();
        $text = $this->callTool($token, 'read_ticket', ['number' => '7001'])['content'][0]['text'];
        self::assertStringContainsString("- Stages for post_note (seenStage 10): 11 Backlog, 13 Review, 16 In Bearbeitung\n- Stage to close the ticket with post_note, only if the user explicitly asks for it (seenStage 10): 15 Erledigt\n", $text);

        $arguments = ['number' => '7001', 'text' => 'Done', 'stage' => self::DONE, 'seenStage' => 10];
        $answer = $this->callTool($token, 'post_note', $arguments)['structuredContent'];
        self::assertSame(['Erledigt', true], [$answer['stage'], $answer['stageChanged']]);
        self::assertSame($answer, $this->callTool($token, 'post_note', $arguments)['structuredContent']);
        self::assertCount(1, $this->odoo->records->writes);

        $text = $this->callTool($token, 'read_ticket', ['number' => '7001'])['content'][0]['text'];
        self::assertStringContainsString("- Stage: Erledigt\n- Stage to reopen the ticket with post_note, only if the user explicitly asks for it (seenStage 15): 16 In Bearbeitung\n", $text);
        $answer = $this->callTool($token, 'post_note', ['number' => '7001', 'text' => 'Again', 'stage' => self::IN_PROGRESS, 'seenStage' => self::DONE])['structuredContent'];
        self::assertSame(['In Bearbeitung', true], [$answer['stage'], $answer['stageChanged']]);
    }

    public function testAssistantCannotProposeClosingInAMessage(): void
    {
        $token = $this->createToken();

        self::assertStringContainsString('- Stages you can propose: in_progress (In Bearbeitung)', $this->callTool($token, 'read_customer_message', ['number' => '7001'])['content'][0]['text']);

        $this->callMcp($token, 'initialize', self::INITIALIZATION);
        $session = $this->client->getResponse()->headers->get('Mcp-Session-Id');
        $this->requestMcp($token, 'tools/call', ['name' => 'create_customer_message', 'arguments' => ['number' => '7001', 'text' => 'Fertig', 'stage' => 'done']], $session);
        self::assertStringContainsString('must be one of the allowed values', $this->json()['error']['message']);
        self::assertNull($this->get(self::TASK.'/customer-message')['message']);
    }

    /**
     * @return array<mixed> the stages to confirm, empty if the stage should stay
     */
    private function suggestNote(): array
    {
        $this->send('POST', self::TASK.'/notes/suggestion', ['text' => 'fertig', 'instruction' => '', 'files' => []]);
        self::assertResponseIsSuccessful();

        return $this->json()['stage'] ?? [];
    }

    private function postNote(int $stage, int $seen): void
    {
        $this->send('POST', self::TASK.'/notes', ['text' => 'Note '.$stage]);
        self::assertResponseStatusCodeSame(201);
        $this->send('POST', '/api/ticket-notes/'.$this->json()['id'].'/posting', ['stage' => ['id' => $stage, 'seen' => $seen]]);
        self::assertResponseIsSuccessful();
    }
}
