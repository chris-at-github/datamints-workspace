<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;

final class TicketDraftTest extends ApiTestCase
{
    public function testRawTextPrefillsTheDescriptionAndStays(): void
    {
        $this->signIn('anna');
        $draft = $this->create(['title' => ' Login fails ', 'rawText' => "Kim called.\n* again"]);

        self::assertSame('Login fails', $draft['title']);
        self::assertSame("Kim called.\n* again", $draft['description']);
        self::assertFalse($draft['includeRawText']);

        $this->send('PATCH', '/api/ticket-drafts/'.$draft['id'], ['description' => 'Better text', 'rawText' => 'Changed']);
        self::assertResponseIsSuccessful();
        $changed = $this->get('/api/ticket-drafts/'.$draft['id']);

        self::assertSame('Login fails', $changed['title']);
        self::assertSame('Better text', $changed['description']);
        self::assertSame("Kim called.\n* again", $changed['rawText']);
    }

    public function testDraftNeedsTitleOrRawText(): void
    {
        $this->signIn('anna');
        $this->create(['title' => 'Only a title']);
        $this->create(['rawText' => 'Only a text']);

        $this->send('POST', '/api/ticket-drafts', ['title' => ' ', 'rawText' => "\n"]);

        $this->assertProblem(422, 'draft_empty');
    }

    public function testTargetIsStoredAndRecentlyUsed(): void
    {
        $this->signIn('anna');
        $id = $this->create(['title' => 'New shop'])['id'];

        $this->send('PATCH', '/api/ticket-drafts/'.$id, ['target' => ['type' => 'project', 'id' => 40]]);

        self::assertResponseIsSuccessful();
        self::assertSame(['type' => 'project', 'id' => 40, 'name' => 'Shop Relaunch', 'customer' => 'Kiwi GmbH'], $this->json()['target']);
        self::assertSame(['Shop Relaunch'], array_column($this->get('/api/ticket-finder/groups/project')['recent'], 'name'));

        $this->send('PATCH', '/api/ticket-drafts/'.$id, ['target' => ['type' => 'helpdesk', 'id' => 999]]);
        $this->assertProblem(404, 'group_not_found');
    }

    public function testDraftsAreInTheListAlsoWithoutOdoo(): void
    {
        $this->signIn('anna');
        $first = $this->create(['title' => 'First'])['id'];
        $this->create(['title' => 'Second']);
        self::getContainer()->get(Connection::class)->executeStatement("UPDATE ticket_draft SET last_activity_at = '2026-12-01 10:00:00'");
        self::getContainer()->get('doctrine')->getManager()->clear();
        $this->send('PUT', '/api/tickets/project/7001/entry');
        $this->send('PATCH', '/api/ticket-drafts/'.$first, ['title' => 'First again']);
        $this->odoo->reachable = false;

        $list = $this->get('/api/tickets');

        self::assertSame('odoo_unreachable', $list['refreshError']);
        self::assertSame(['Build the checkout'], array_column($list['tickets'], 'title'));
        self::assertSame(['First again', 'Second'], array_column($list['drafts'], 'title'));
        self::assertSame('open', $list['drafts'][0]['state']);
        self::assertNull($list['drafts'][0]['type']);
    }

    public function testArchivingRestoringAndDeleting(): void
    {
        $this->signIn('anna');
        $path = '/api/ticket-drafts/'.$this->create(['title' => 'Idea'])['id'];

        $this->send('PATCH', $path, ['archived' => true]);
        self::assertTrue($this->json()['archived']);
        self::assertSame([], $this->get('/api/tickets')['drafts']);
        self::assertSame(['Idea'], array_column($this->get('/api/tickets?archived=1')['drafts'], 'title'));

        $this->send('PATCH', $path, ['archived' => false]);
        self::assertSame(['Idea'], array_column($this->get('/api/tickets')['drafts'], 'title'));

        $this->send('DELETE', $path);
        self::assertResponseStatusCodeSame(204);
        $this->send('GET', $path);
        $this->assertProblem(404, 'draft_not_found');
    }

    #[DataProvider('provideRequestsForOneDraft')]
    public function testDraftOfAnotherUserIsUnknown(string $method): void
    {
        $this->signIn('anna');
        $id = $this->create(['title' => 'Private'])['id'];
        $this->signIn('ben');

        $this->send($method, '/api/ticket-drafts/'.$id, 'PATCH' === $method ? ['title' => 'Taken'] : null);

        $this->assertProblem(404, 'draft_not_found');
        self::assertSame([], $this->get('/api/tickets')['drafts']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRequestsForOneDraft(): iterable
    {
        yield 'show' => ['GET'];
        yield 'change' => ['PATCH'];
        yield 'delete' => ['DELETE'];
    }

    public function testSubtaskHasItsParentAndNoTarget(): void
    {
        $this->signIn('anna');
        $this->send('PUT', '/api/tickets/project/7001/entry');

        $draft = $this->create(['parentId' => 7001]);

        self::assertSame(['type' => 'project', 'id' => 7001, 'number' => '7001', 'title' => 'Build the checkout', 'group' => 'Shop Relaunch'], $draft['parent']);
        $listed = $this->get('/api/tickets')['drafts'][0];
        self::assertSame('project', $listed['type']);
        self::assertSame('Shop Relaunch', $listed['group']);

        $this->send('PATCH', '/api/ticket-drafts/'.$draft['id'], ['target' => ['type' => 'project', 'id' => 40]]);
        $this->assertProblem(422, 'subtask_target');
    }

    public function testSubtaskNeedsAMainTaskOfTheOwnList(): void
    {
        $this->signIn('anna');
        $this->send('POST', '/api/ticket-drafts', ['parentId' => 7001]);
        $this->assertProblem(422, 'parent_not_in_list');

        $this->send('PUT', '/api/tickets/project/7010/entry');
        $this->send('POST', '/api/ticket-drafts', ['parentId' => 7010]);
        $this->assertProblem(422, 'parent_is_subtask');
    }

    public function testPreviewIsSafeHtml(): void
    {
        $this->signIn('anna');

        $this->send('POST', '/api/ticket-drafts/preview', ['markdown' => "- [x] Done\n\n<script>alert(1)</script>"]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<ul class="o_checklist"><li class="o_checked">Done</li></ul>', $this->json()['html']);
        self::assertStringNotContainsString('<script', $this->json()['html']);
    }

    public function testDraftsNeedLogin(): void
    {
        $this->send('POST', '/api/ticket-drafts', ['title' => 'Nobody']);

        $this->assertProblem(401, 'not_authenticated');
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<mixed>
     */
    private function create(array $data): array
    {
        $this->send('POST', '/api/ticket-drafts', $data);
        self::assertResponseStatusCodeSame(201);

        return $this->json();
    }
}
