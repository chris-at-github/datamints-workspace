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
    private const int LOGIN = 1_000_000;
    private const int MAX_IDLE = 604800;

    #[DataProvider('provideIdleTimes')]
    public function testEndsSessionAfterMaximumIdleTime(int $idleSeconds, bool $expectedToSurvive): void
    {
        $session = $this->createSession();

        $this->request($session, self::LOGIN + $idleSeconds);

        self::assertSame($expectedToSurvive, $session->has('user'));
    }

    public function testUseExtendsTheSession(): void
    {
        $session = $this->createSession();
        $this->request($session, self::LOGIN + self::MAX_IDLE);
        $this->request($session, self::LOGIN + 2 * self::MAX_IDLE);

        self::assertTrue($session->has('user'));
    }

    #[DataProvider('provideFirstUses')]
    public function testPollingDoesNotExtendTheSession(bool $isUsedFirst): void
    {
        $session = $this->createSession();

        if ($isUsedFirst) {
            $this->request($session, self::LOGIN);
        }

        $this->request($session, self::LOGIN + self::MAX_IDLE, isIgnored: true);
        self::assertTrue($session->has('user'));

        // Symfony has counted the polling as use by now.
        $this->request($session, self::LOGIN + self::MAX_IDLE + 1, isIgnored: true);
        self::assertFalse($session->has('user'));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function provideFirstUses(): iterable
    {
        yield 'after a use' => [true];
        yield 'right after the login' => [false];
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function provideIdleTimes(): iterable
    {
        yield 'used recently' => [604800, true];
        yield 'idle for more than 7 days' => [604801, false];
    }

    private function createSession(): Session
    {
        $storage = new MockArraySessionStorage();
        $storage->setSessionData(['_sf2_meta' => ['c' => self::LOGIN, 'u' => self::LOGIN, 'l' => 0], '_sf2_attributes' => ['user' => 'anna']]);

        return new Session($storage);
    }

    private function request(Session $session, int $time, bool $isIgnored = false): void
    {
        $request = new Request(attributes: [SessionIdleListener::IGNORED => $isIgnored], cookies: [$session->getName() => 'id']);
        $request->setSession($session);

        new SessionIdleListener(new MockClock('@'.$time), self::MAX_IDLE)(new RequestEvent(self::createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));
        $session->save();
    }
}
