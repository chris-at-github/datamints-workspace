<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Symfony renders errors as Problem Details (RFC 9457) when the request format is JSON.
 * Without this listener the format depends on the Accept header of the client.
 */
// Runs before the router (priority 32), so that unknown routes are covered as well.
#[AsEventListener(priority: 64)]
final class ApiRequestFormatListener
{
    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (str_starts_with($request->getPathInfo().'/', '/api/')) {
            $request->setRequestFormat('json');
        }
    }
}
