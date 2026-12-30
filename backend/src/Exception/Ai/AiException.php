<?php

declare(strict_types=1);

namespace App\Exception\Ai;

/**
 * Base of all AI errors. Messages never contain the API key or the texts that were sent.
 */
abstract class AiException extends \RuntimeException
{
}
