<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Exception\Ai\AiException;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

// Runs after Symfony has logged the exception (priority 0) and before it renders its own response (priority -128).
#[AsEventListener(priority: -10)]
final class ApiProblemListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if ($exception instanceof OdooException) {
            $exception = ApiProblemException::fromOdoo($exception);
        }

        if ($exception instanceof AiException) {
            $exception = ApiProblemException::fromAi($exception);
        }

        if ($exception instanceof ApiProblemException) {
            $event->setResponse($exception->toResponse());
        }
    }
}
