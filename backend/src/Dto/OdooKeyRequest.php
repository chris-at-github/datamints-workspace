<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class OdooKeyRequest
{
    // Checked by the OdooClientFactory: validation errors would repeat the key in the response.
    public function __construct(
        #[\SensitiveParameter]
        public string $apiKey,
    ) {
    }
}
