<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * A token right after its creation, the only time it can be read.
 */
final readonly class NewMcpToken
{
    public function __construct(
        #[\SensitiveParameter]
        public string $token,
        // Sets up the server in Claude Code, with the token.
        #[\SensitiveParameter]
        public string $command,
    ) {
    }
}
