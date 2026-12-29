<?php

declare(strict_types=1);

namespace App\EventListener;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Ends sessions that were not used for too long. PHP only removes old session files at random.
 */
// Runs after the session is available (priority 128) and before the firewall reads the user from it (priority 8).
#[AsEventListener(priority: 16)]
final readonly class SessionIdleListener
{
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

        if ($this->clock->now()->getTimestamp() - $session->getMetadataBag()->getLastUsed() > $this->maxIdleSeconds) {
            $session->invalidate();
        }
    }
}
