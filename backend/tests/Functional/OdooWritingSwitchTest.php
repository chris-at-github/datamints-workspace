<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;

/**
 * An instance that may not write to Odoo.
 */
final class OdooWritingSwitchTest extends ApiTestCase
{
    private const string TASK = '/api/tickets/project/7001';

    protected function setUp(): void
    {
        $_ENV['ODOO_WRITING_ENABLED'] = '0';
        parent::setUp();
        $this->signIn('anna');
        $this->send('PUT', self::TASK.'/entry');
    }

    protected function tearDown(): void
    {
        $_ENV['ODOO_WRITING_ENABLED'] = '1';
        parent::tearDown();
    }

    public function testRefusesEverythingThatWritesBeforeAnythingHappens(): void
    {
        $this->send('POST', '/api/ticket-drafts', ['title' => 'Draft', 'parentId' => 7001]);
        $draft = '/api/ticket-drafts/'.$this->json()['id'];
        $this->send('POST', self::TASK.'/notes', ['text' => 'Text']);
        $note = '/api/ticket-notes/'.$this->json()['id'];
        $this->upload(self::TASK.'/files');
        $before = [$this->get($draft), $this->get(self::TASK.'/notes'), $this->get(self::TASK.'/files')];
        $this->odoo->requestedPaths = [];

        foreach ([
            ['POST', $draft.'/ticket', ['version' => 1]],
            ['PUT', $draft.'/ticket', ['id' => 7001]],
            ['PATCH', self::TASK.'/texts', ['title' => ['text' => 'New', 'hash' => 'any']]],
            ['POST', self::TASK.'/revisions/1/restoration', ['title' => 'any']],
            ['POST', self::TASK.'/suggestion', ['field' => 'description', 'text' => 'Text']],
            ['POST', self::TASK.'/notes/suggestion', ['text' => 'Text']],
            ['POST', $note.'/posting', null],
            ['PATCH', self::TASK.'/messages/1/text', ['text' => 'New', 'hash' => 'any']],
            ['POST', self::TASK.'/files/transfer', null],
        ] as [$method, $path, $data]) {
            $this->send($method, $path, $data);
            $this->assertProblem(403, 'odoo_writing_disabled');
        }

        self::assertSame([], $this->odoo->requestedPaths);
        self::assertSame([], $this->ai->inputs);
        self::assertSame($before, [$this->get($draft), $this->get(self::TASK.'/notes'), $this->get(self::TASK.'/files')]);
    }

    public function testDraftsOfClaudeStayInTheWorkspaceAndArePossible(): void
    {
        $token = $this->createToken();
        $draft = $this->callTool($token, 'create_draft', ['title' => 'Login'])['structuredContent'];
        $this->callTool($token, 'change_draft', ['draft' => $draft['draft'], 'version' => $draft['version'], 'title' => 'Login fails']);

        self::assertSame('Login fails', $this->get('/api/ticket-drafts/'.$draft['draft'])['title']);
    }

    public function testMessagesOfTheAssistantStayInTheWorkspaceAndArePossible(): void
    {
        $token = $this->createToken();
        $this->send('PUT', '/api/tickets/project/7001/entry', ['released' => true]);

        foreach ([['create_customer_message', ['text' => 'Hallo']], ['change_customer_message', ['version' => 1, 'text' => 'Hallo Kim']], ['prepare_upload', ['forCustomerMessage' => true]]] as [$tool, $arguments]) {
            self::assertArrayHasKey('structuredContent', $this->callTool($token, $tool, ['number' => '7001', ...$arguments]));
        }
    }

    public function testRefusesTheToolsOfClaude(): void
    {
        $token = $this->createToken();
        $this->send('PATCH', self::TASK.'/entry', ['released' => true]);
        $this->odoo->requestedPaths = [];

        foreach ([
            ['post_note', ['number' => '7001', 'text' => 'Text']],
            ['change_note', ['number' => '7001', 'message' => 501, 'version' => 'any', 'text' => 'Text']],
            ['change_ticket', ['number' => '7001', 'field' => 'title', 'version' => 'any', 'text' => 'New']],
            ['restore_ticket', ['number' => '7001', 'revision' => 1]],
            ['prepare_upload', ['number' => '7001']],
            ['create_subtask', ['parent' => '7001', 'title' => 'Part']],
        ] as [$tool, $arguments]) {
            $this->assertToolError('Writing to Odoo is switched off.', $this->callTool($token, $tool, $arguments));
        }

        self::assertSame([], $this->odoo->requestedPaths);
        self::assertSame([], $this->get(self::TASK.'/notes'));
        self::assertSame([], $this->get('/api/tickets')['drafts']);
    }

    public function testStillReads(): void
    {
        self::assertFalse($this->get('/api/me')['odooWritingEnabled']);
        self::assertSame('Build the checkout', $this->get(self::TASK)['title']);
        self::assertNotEmpty($this->get(self::TASK.'/conversation')['messages']);
        self::assertSame('Build the checkout', $this->get(self::TASK.'/texts')['title']['text']);
    }
}
