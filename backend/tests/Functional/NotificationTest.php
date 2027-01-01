<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * The requests are tested in ReleaseRequestTest.
 */
final class NotificationTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2027-01-01 12:00:00');
        $this->signIn('anna');
        $this->token = $this->createToken();
    }

    public function testTellsAboutDraftsOfTheAssistant(): void
    {
        self::assertSame(['requests' => [], 'drafts' => []], $this->get('/api/notifications'));

        $first = $this->createDraft('First');
        // The answer got lost on the way to the assistant.
        $this->createDraft('First');
        $second = $this->createDraft('Second');
        $this->odoo->requestedPaths = [];

        self::assertSame([['id' => $second, 'title' => 'Second'], ['id' => $first, 'title' => 'First']], $this->getDrafts());
        self::assertSame([], $this->odoo->requestedPaths);
    }

    public function testLeavesOutOwnDraftsAndSubtasks(): void
    {
        $this->send('POST', '/api/ticket-drafts', ['title' => 'Own', 'rawText' => '']);
        self::assertResponseIsSuccessful();
        $this->send('PUT', '/api/tickets/project/7001/entry', ['released' => true]);
        $this->odoo->losesCreateAnswer = true;
        $this->callTool($this->token, 'create_subtask', ['parent' => '7001', 'title' => 'Subtask']);

        // Both are drafts in the list.
        self::assertCount(2, $this->get('/api/tickets')['drafts']);
        self::assertSame([], $this->getDrafts());
    }

    public function testArchivedAndCreatedDraftsStay(): void
    {
        $archived = $this->createDraft('Archived');
        $this->send('PATCH', '/api/ticket-drafts/'.$archived, ['archived' => true]);
        $created = $this->createDraft('Created', ['targetType' => 'project', 'target' => 40]);
        $this->sendToDraft('POST', '/api/ticket-drafts/'.$created, '/ticket');
        self::assertResponseIsSuccessful();

        self::assertSame([$created, $archived], array_column($this->getDrafts(), 'id'));
    }

    public function testDraftIsNoNewsAfterADay(): void
    {
        $this->createDraft('Old');
        self::mockTime('2027-01-02 12:00:00');
        self::assertCount(1, $this->getDrafts());

        self::mockTime('2027-01-02 12:00:01');
        self::assertSame([], $this->getDrafts());
    }

    public function testDraftsOfOthersStayHidden(): void
    {
        $this->createDraft('Of Anna');

        $this->signIn('ben');

        self::assertSame([], $this->getDrafts());
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function createDraft(string $title, array $arguments = []): int
    {
        $result = $this->callTool($this->token, 'create_draft', ['title' => $title, ...$arguments]);
        self::assertFalse($result['isError'], $result['content'][0]['text']);

        return $result['structuredContent']['draft'];
    }

    /**
     * @return array<mixed>
     */
    private function getDrafts(): array
    {
        return $this->get('/api/notifications')['drafts'];
    }
}
