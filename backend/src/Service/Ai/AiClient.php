<?php

declare(strict_types=1);

namespace App\Service\Ai;

use App\Dto\Ai\AiAnswer;
use App\Exception\Ai\AiException;

/**
 * An AI provider. Everything that is special about it stays in the implementation.
 */
interface AiClient
{
    /**
     * @param string               $instructions the rules the AI follows
     * @param string               $input        the texts it works on
     * @param array<string, mixed> $schema       JSON schema of the answer, an object
     *
     * @throws AiException
     */
    public function ask(string $instructions, string $input, array $schema): AiAnswer;
}
