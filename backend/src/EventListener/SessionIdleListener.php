<?php

declare(strict_types=1);

namespace App\EventListener;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Ends sessions that were not used for too long. PHP only removes old session files at random.
 *
 * Keeps its own time of the last use, because Symfony also counts requests an open page sends by itself.
 */
// Runs after the session is available (priority 128) and before the firewall reads the user from it (priority 8).
#[AsEventListener(priority: 16)]
final readonly class SessionIdleListener
{
    // Default of a route whose requests are no use of the workspace.
    public const string IGNORED = '_ignored_by_idle_time';

    private const string LAST_USED = 'app.last_used';

    public function __construct(
        private ClockInterface $clock,
        #[Autowire(param: 'app.session_max_idle_seconds')]
        private int $maxIdleSeconds,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || !$request->hasPreviousSession()) {
            return;
        }

        $session = $request->getSession();
        $session->start();

        $now = $this->clock->now()->getTimestamp();
        // The first request after the login has no own time yet.
        $lastUsed = $session->get(self::LAST_USED, $session->getMetadataBag()->getLastUsed());

        if ($now - $lastUsed > $this->maxIdleSeconds) {
            $session->invalidate();

            return;
        }

        $session->set(self::LAST_USED, $request->attributes->getBoolean(self::IGNORED) ? $lastUsed : $now);
    }
}
