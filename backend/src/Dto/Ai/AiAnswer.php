<?php

declare(strict_types=1);

namespace App\Dto\Ai;

final readonly class AiAnswer
{
    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(
        // Decoded, but not checked against the schema: not every provider follows it strictly.
        public array $data,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
    ) {
    }
}
