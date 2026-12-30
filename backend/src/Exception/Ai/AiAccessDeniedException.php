<?php

declare(strict_types=1);

namespace App\Exception\Ai;

/**
 * The provider does not accept the key, or its credit is used up.
 */
final class AiAccessDeniedException extends AiException
{
}
