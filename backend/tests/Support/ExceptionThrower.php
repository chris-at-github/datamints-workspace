<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;

/**
 * Lets a test simulate a controller that fails with a given exception.
 */
#[AsEventListener]
final class ExceptionThrower
{
    public static ?\Throwable $exception = null;

    public function __invoke(ControllerEvent $event): void
    {
        // Symfony renders the error in a sub-request, which must not fail again.
        if ($event->isMainRequest() && self::$exception instanceof \Throwable) {
            throw self::$exception;
        }
    }
}
