<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class TicketFinderTest extends ApiTestCase
{
    public function testFindsBothTypesByNumber(): void
    {
        $this->signIn('anna');

        self::assertSame([
            ['type' => 'project', 'id' => 7001, 'number' => '7001', 'title' => 'Build the checkout', 'stage' => 'In progress', 'group' => 'Shop Relaunch', 'favorite' => false, 'added' => false],
            ['type' => 'helpdesk', 'id' => 100, 'number' => '7001', 'title' => 'Printer is offline', 'stage' => 'New', 'group' => 'Support Alpha', 'favorite' => false, 'added' => false],
        ], $this->get('/api/ticket-finder/number/7001'));

        // Also closed and archived tickets, but none the user may not read.
        self::assertSame(['Closed request'], array_column($this->get('/api/ticket-finder/number/7002'), 'title'));
        self::assertSame([], $this->get('/api/ticket-finder/number/7003'));
    }

    public function testRecentlyWorkedHasOpenAssignedTicketsOfBothTypes(): void
    {
        $this->signIn('anna');
        self::assertSame(['Build the checkout', 'Printer is offline'], array_column($this->get('/api/ticket-finder/recently-worked'), 'title'));

        $this->signIn('ben');
        self::assertSame(['Build the checkout', 'Only for Ben', 'Payment form'], array_column($this->get('/api/ticket-finder/recently-worked'), 'title'));
    }

    public function testFavoritesBelongToOneUser(): void
    {
        $this->signIn('anna');
        $this->send('PUT', '/api/ticket-finder/favorites/helpdesk/100');
        self::assertResponseStatusCodeSame(204);
        // Adding it again is no error.
        $this->send('PUT', '/api/ticket-finder/favorites/helpdesk/100');
        self::assertResponseStatusCodeSame(204);
        $this->send('PUT', '/api/ticket-finder/favorites/project/7001');

        self::assertSame(['Printer is offline', 'Build the checkout'], array_column($this->get('/api/ticket-finder/favorites'), 'title'));
        self::assertSame([true, true], array_column($this->get('/api/ticket-finder/number/7001'), 'favorite'));

        $this->signIn('ben');
        self::assertSame([], $this->get('/api/ticket-finder/favorites'));
        self::assertSame([false, false], array_column($this->get('/api/ticket-finder/number/7001'), 'favorite'));
        $this->send('DELETE', '/api/ticket-finder/favorites/helpdesk/100');
        self::assertResponseStatusCodeSame(204);

        $this->signIn('anna');
        self::assertCount(2, $this->get('/api/ticket-finder/favorites'));
        $this->send('DELETE', '/api/ticket-finder/favorites/helpdesk/100');
        self::assertSame(['Build the checkout'], array_column($this->get('/api/ticket-finder/favorites'), 'title'));
    }

    public function testFavoritesDoNotNeedOdoo(): void
    {
        $this->signIn('anna');
        $this->send('PUT', '/api/ticket-finder/favorites/helpdesk/100');
        $this->odoo->reachable = false;

        self::assertCount(1, $this->get('/api/ticket-finder/favorites'));
    }

    public function testTicketOfAnotherUserCannotBeAFavorite(): void
    {
        $this->signIn('anna');

        $this->send('PUT', '/api/ticket-finder/favorites/helpdesk/102');

        $this->assertProblem(404, 'ticket_not_found');
        self::assertSame([], $this->get('/api/ticket-finder/favorites'));
    }

    public function testSearchesTeamsByNameAndProjectsByNameOrCustomer(): void
    {
        $this->signIn('anna');

        $teams = $this->get('/api/ticket-finder/groups/helpdesk/search?query=support');
        self::assertSame(2, $teams['total']);
        self::assertSame(['Support Alpha', 'Support Beta'], array_column($teams['groups'], 'name'));

        self::assertSame(
            ['groups' => [['type' => 'project', 'id' => 40, 'name' => 'Shop Relaunch', 'customer' => 'Kiwi GmbH', 'pinned' => false]], 'total' => 1],
            $this->get('/api/ticket-finder/groups/project/search?query=kiwi'),
        );
        // Without the archived project.
        self::assertCount(1, $this->get('/api/ticket-finder/groups/project/search?query=shop')['groups']);
    }

    public function testShortSearchIsRejected(): void
    {
        $this->signIn('anna');

        $this->send('GET', '/api/ticket-finder/groups/helpdesk/search?query=s');

        self::assertResponseStatusCodeSame(400);
    }

    public function testOpenedGroupIsRememberedForTheUser(): void
    {
        $this->signIn('anna');

        $opened = $this->get('/api/ticket-finder/groups/project/40/tickets');
        self::assertSame('Kiwi GmbH', $opened['group']['customer']);
        self::assertSame(['Build the checkout'], array_column($opened['tickets'], 'title'));
        self::assertSame(['Build the checkout', 'Payment form'], array_column($this->get('/api/ticket-finder/groups/project/40/tickets?onlyAssigned=0')['tickets'], 'title'));
        self::assertSame(['Printer is offline'], array_column($this->get('/api/ticket-finder/groups/helpdesk/5/tickets?onlyAssigned=0')['tickets'], 'title'));

        $groups = $this->get('/api/ticket-finder/groups/project');
        self::assertSame([], $groups['pinned']);
        self::assertSame(['Shop Relaunch'], array_column($groups['recent'], 'name'));

        $this->signIn('ben');
        self::assertSame(['pinned' => [], 'recent' => []], $this->get('/api/ticket-finder/groups/project'));
    }

    public function testPinsAndUnpinsGroups(): void
    {
        $this->signIn('anna');
        $this->send('PUT', '/api/ticket-finder/groups/helpdesk/6/pin');
        self::assertResponseStatusCodeSame(204);

        self::assertSame(['Support Beta'], array_column($this->get('/api/ticket-finder/groups/helpdesk')['pinned'], 'name'));
        self::assertSame([false, true], array_column($this->get('/api/ticket-finder/groups/helpdesk/search?query=support')['groups'], 'pinned'));

        $this->send('DELETE', '/api/ticket-finder/groups/helpdesk/6/pin');
        self::assertResponseStatusCodeSame(204);
        // Never opened, so it is not a recently used group either.
        self::assertSame(['pinned' => [], 'recent' => []], $this->get('/api/ticket-finder/groups/helpdesk'));
    }

    public function testUnknownGroupAndTypeAreNotFound(): void
    {
        $this->signIn('anna');

        $this->send('GET', '/api/ticket-finder/groups/project/999/tickets');
        $this->assertProblem(404, 'group_not_found');
        $this->send('GET', '/api/ticket-finder/groups/unknown');
        self::assertResponseStatusCodeSame(404);
    }

    public function testMissingKeyHasItsOwnCode(): void
    {
        $this->signIn('anna', withKey: false);

        $this->send('GET', '/api/ticket-finder/recently-worked');

        $this->assertProblem(422, 'odoo_key_missing');
    }

    public function testRejectedKeyIsRemembered(): void
    {
        $this->signIn('anna');
        $this->odoo->acceptsKeys = false;

        $this->send('GET', '/api/ticket-finder/recently-worked');

        $this->assertProblem(422, 'odoo_key_rejected');
        self::assertSame('rejected', $this->get('/api/me')['odooKeyStatus']);
    }

    public function testUnreachableOdooIsReported(): void
    {
        $this->signIn('anna');
        $this->odoo->reachable = false;

        $this->send('GET', '/api/ticket-finder/number/7001');

        $this->assertProblem(503, 'odoo_unreachable');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideEndpoints(): iterable
    {
        yield 'favorites' => ['GET', '/api/ticket-finder/favorites'];
        yield 'number' => ['GET', '/api/ticket-finder/number/7001'];
        yield 'pin' => ['PUT', '/api/ticket-finder/groups/helpdesk/6/pin'];
    }

    #[DataProvider('provideEndpoints')]
    public function testEndpointsNeedLogin(string $method, string $path): void
    {
        $this->send($method, $path);

        $this->assertProblem(401, 'not_authenticated');
        self::assertSame([], $this->odoo->requestedPaths);
    }
}
