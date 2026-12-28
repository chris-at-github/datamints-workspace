<?php

declare(strict_types=1);

namespace App\Service\Odoo;

use App\Exception\Odoo\OdooConfigurationException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class OdooClientFactory
{
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(env: 'ODOO_URL')]
        private string $odooUrl,
    ) {
    }

    /**
     * Creates a client that acts as the owner of the API key.
     *
     * @throws OdooConfigurationException
     */
    public function create(#[\SensitiveParameter] string $apiKey): OdooClient
    {
        if ('' === $this->odooUrl) {
            throw new OdooConfigurationException('ODOO_URL is not set.');
        }

        // The API key must not be sent over an unencrypted connection.
        if (!str_starts_with($this->odooUrl, 'https://') || false === filter_var($this->odooUrl, \FILTER_VALIDATE_URL)) {
            throw new OdooConfigurationException('ODOO_URL must be a valid URL that starts with https://.');
        }

        if ('' === $apiKey) {
            throw new OdooConfigurationException('The Odoo API key is not set.');
        }

        if (1 !== preg_match('/\A[\x21-\x7E]+\z/', $apiKey)) {
            throw new OdooConfigurationException('The Odoo API key contains invalid characters, e.g. a space or a line break.');
        }

        return new OdooClient($this->httpClient, rtrim($this->odooUrl, '/'), $apiKey);
    }
}
