<?php

declare(strict_types=1);

namespace App\Service\Odoo;

use App\Exception\Odoo\OdooConfigurationException;
use App\Exception\Odoo\OdooMalformedKeyException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class OdooClientFactory
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private OdooConfiguration $configuration,
    ) {
    }

    /**
     * Creates a client that acts as the owner of the API key.
     *
     * @param (\Closure(): void)|null $onRejectedKey called when Odoo does not accept the key
     *
     * @throws OdooConfigurationException
     * @throws OdooMalformedKeyException
     */
    public function create(#[\SensitiveParameter] string $apiKey, ?\Closure $onRejectedKey = null): OdooClient
    {
        $baseUrl = $this->configuration->getBaseUrl();

        if ('' === $apiKey) {
            throw new OdooMalformedKeyException('The Odoo API key is not set.');
        }

        if (1 !== preg_match('/\A[\x21-\x7E]+\z/', $apiKey)) {
            throw new OdooMalformedKeyException('The Odoo API key contains invalid characters, e.g. a space or a line break.');
        }

        return new OdooClient($this->httpClient, $baseUrl, $apiKey, $this->configuration, $onRejectedKey);
    }
}
