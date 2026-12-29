<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\SessionIdleListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class SessionIdleListenerTest extends TestCase
{
    #[DataProvider('provideIdleTimes')]
    public function testEndsSessionAfterMaximumIdleTime(int $idleSeconds, bool $expectedToSurvive): void
    {
        $lastUsed = 1_000_000;
        $storage = new MockArraySessionStorage();
        $storage->setSessionData(['_sf2_meta' => ['c' => $lastUsed, 'u' => $lastUsed, 'l' => 0], '_sf2_attributes' => ['user' => 'anna']]);
        $session = new Session($storage);
        $request = new Request(cookies: [$session->getName() => 'id']);
        $request->setSession($session);
        $event = new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);

        new SessionIdleListener(new MockClock('@'.($lastUsed + $idleSeconds)), 604800)($event);

        self::assertSame($expectedToSurvive, $session->has('user'));
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function provideIdleTimes(): iterable
    {
        yield 'used recently' => [604800, true];
        yield 'idle for more than 7 days' => [604801, false];
    }
}
