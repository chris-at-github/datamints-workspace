<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class ReleaseRequestTest extends ApiTestCase
{
    use ClockSensitiveTrait;

    private const string REQUESTS = '/api/release-requests';
    private const array TASK = ['type' => 'project', 'id' => 7001];
    private const array FORM = ['type' => 'project', 'number' => '7010', 'title' => 'Payment form', 'group' => 'Shop Relaunch'];

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime('2027-01-01 12:00:00');
        $this->signIn('anna');
        $this->token = $this->createToken();
    }

    public function testClaudeAsksAndTheUserReleases(): void
    {
        $answer = $this->ask('O-7010');

        // Nothing else about a ticket that is not released.
        self::assertSame(['status' => 'pending', 'tickets' => [self::FORM], 'url' => 'https://datamints-workspace.ddev.site:5173/tickets'], $answer);
        $requests = $this->getRequests();
        self::assertSame(['7010'], array_column($requests, 'number'));
        self::assertSame([['type' => 'project', 'id' => 7010, 'number' => '7010', 'title' => 'Payment form', 'group' => 'Shop Relaunch']], $requests[0]['tickets']);
        self::assertTrue($this->callTool($this->token, 'read_ticket', ['number' => '7010'])['isError']);

        $this->release($requests[0]['id'], ['type' => 'project', 'id' => 7010]);
        self::assertResponseStatusCodeSame(204);

        self::assertSame('released', $this->ask('7010')['status']);
        self::assertSame([], $this->getRequests());
        self::assertSame([7010], array_column($this->get('/api/tickets')['tickets'], 'id'));
    }

    public function testAskingAgainCallsOdooOnlyOnce(): void
    {
        $this->ask('7010');
        $this->odoo->requestedPaths = [];

        self::assertSame('pending', $this->ask('7010')['status']);
        self::assertSame([], $this->odoo->requestedPaths);
        self::assertCount(1, $this->getRequests());
    }

    public function testUserChoosesBetweenTwoTicketsWithTheSameNumber(): void
    {
        self::assertSame(['project', 'helpdesk'], array_column($this->ask('7001')['tickets'], 'type'));

        $this->release($this->getRequests()[0]['id'], self::TASK);

        $answer = $this->ask('7001');
        self::assertSame(['released', ['project']], [$answer['status'], array_column($answer['tickets'], 'type')]);
        self::assertSame([], $this->getRequests());
    }

    public function testNextToAReleasedTicketTheOtherOneNeedsItsType(): void
    {
        $this->send('PUT', '/api/tickets/project/7001/entry', ['released' => true]);
        self::assertSame('released', $this->ask('7001')['status']);

        self::assertSame('pending', $this->ask('7001', 'helpdesk')['status']);
        self::assertSame(['helpdesk'], array_column($this->getRequests()[0]['tickets'], 'type'));
    }

    public function testRequestForTheOtherTypeOffersBoth(): void
    {
        $this->ask('7001', 'helpdesk');

        self::assertSame(['project'], array_column($this->ask('7001', 'project')['tickets'], 'type'));
        self::assertSame([['project', 'helpdesk']], array_map(static fn (array $request): array => array_column($request['tickets'], 'type'), $this->getRequests()));
    }

    public function testRejectedStaysRejectedForADay(): void
    {
        $this->ask('7010');
        $this->send('POST', self::REQUESTS.'/'.$this->getRequests()[0]['id'].'/rejection');
        self::assertResponseStatusCodeSame(204);

        self::mockTime('2027-01-02 12:00:00');
        self::assertSame('rejected', $this->ask('7010')['status']);
        self::assertSame([], $this->getRequests());

        self::mockTime('2027-01-02 12:00:01');
        self::assertSame('pending', $this->ask('7010')['status']);
        self::assertCount(1, $this->getRequests());
    }

    public function testOpenRequestExpires(): void
    {
        $this->ask('7010');
        $id = $this->getRequests()[0]['id'];

        self::mockTime('2027-01-02 12:00:01');

        self::assertSame([], $this->getRequests());
        $this->release($id, ['type' => 'project', 'id' => 7010]);
        $this->assertProblem(404, 'release_request_not_found');
    }

    public function testReleasingByHandEndsTheRequest(): void
    {
        $this->ask('7010');
        $this->send('PUT', '/api/tickets/project/7010/entry');
        self::assertCount(1, $this->getRequests());

        $this->send('PATCH', '/api/tickets/project/7010/entry', ['released' => true]);

        self::assertSame([], $this->getRequests());
    }

    public function testReleaseRestoresAnArchivedTicket(): void
    {
        $this->send('PUT', '/api/tickets/project/7010/entry', ['released' => true]);
        $this->send('PATCH', '/api/tickets/project/7010/entry', ['archived' => true]);

        self::assertSame('pending', $this->ask('7010')['status']);
        $this->release($this->getRequests()[0]['id'], ['type' => 'project', 'id' => 7010]);

        self::assertSame([true], array_column($this->get('/api/tickets')['tickets'], 'released'));
    }

    public function testUnknownNumberLeavesNoRequest(): void
    {
        $result = $this->callTool($this->token, 'request_ticket_release', ['number' => 'O-999999']);

        self::assertTrue($result['isError']);
        self::assertSame('Odoo has no ticket O-999999, or the user may not read it.', $result['content'][0]['text']);
        self::assertSame([], $this->getRequests());
    }

    public function testOnlyAnOfferedTicketCanBeReleased(): void
    {
        $this->ask('7010');

        $this->release($this->getRequests()[0]['id'], self::TASK);

        $this->assertProblem(404, 'release_request_not_found');
        self::assertSame([], $this->get('/api/tickets')['tickets']);
    }

    public function testRequestsOfOthersStayHidden(): void
    {
        $this->ask('7010');
        $id = $this->getRequests()[0]['id'];

        $this->signIn('ben');
        self::assertSame([], $this->getRequests());
        $this->release($id, ['type' => 'project', 'id' => 7010]);
        $this->assertProblem(404, 'release_request_not_found');
        $this->send('POST', self::REQUESTS.'/'.$id.'/rejection');
        $this->assertProblem(404, 'release_request_not_found');

        $this->signIn('anna');
        self::assertCount(1, $this->getRequests());
    }

    public function testMissingKeyIsExplainedToClaude(): void
    {
        $this->signIn('ben', withKey: false);
        $result = $this->callTool($this->createToken(), 'request_ticket_release', ['number' => '7010']);

        self::assertTrue($result['isError']);
        self::assertStringContainsString('API key', $result['content'][0]['text']);
    }

    public function testPollingDoesNotKeepTheSession(): void
    {
        $this->get('/api/notifications');
        self::mockTime('2027-01-08 12:00:00');
        $this->get('/api/notifications');

        self::mockTime('2027-01-08 12:00:01');
        $this->send('GET', '/api/notifications');

        $this->assertProblem(401, 'not_authenticated');
    }

    /**
     * @return array<mixed>
     */
    private function getRequests(): array
    {
        return $this->get('/api/notifications')['requests'];
    }

    /**
     * @return array<mixed>
     */
    private function ask(string $number, ?string $type = null): array
    {
        $result = $this->callTool($this->token, 'request_ticket_release', ['number' => $number, ...(null === $type ? [] : ['type' => $type])]);
        self::assertFalse($result['isError'], $result['content'][0]['text']);

        return $result['structuredContent'];
    }

    /**
     * @param array{type: string, id: int} $ticket
     */
    private function release(int $id, array $ticket): void
    {
        $this->send('POST', self::REQUESTS.'/'.$id.'/release', $ticket);
    }
}
