<?php

declare(strict_types=1);

namespace App\Exception\Ai;

/**
 * The provider did not answer in time or is overloaded, a later attempt can succeed.
 */
final class AiUnavailableException extends AiException
{
}
