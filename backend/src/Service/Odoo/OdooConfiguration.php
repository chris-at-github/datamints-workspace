<?php

declare(strict_types=1);

namespace App\Service\Odoo;

use App\Exception\Odoo\OdooConfigurationException;
use App\Exception\Odoo\OdooWritingDisabledException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class OdooConfiguration
{
    public function __construct(
        #[Autowire(env: 'ODOO_URL')]
        private string $url,
        #[Autowire(env: 'ODOO_DATABASE')]
        private string $database = '',
        #[Autowire(env: 'bool:ODOO_WRITING_ENABLED')]
        public bool $isWritingEnabled = false,
    ) {
    }

    /**
     * @throws OdooConfigurationException
     */
    public function getBaseUrl(): string
    {
        if ('' === $this->url) {
            throw new OdooConfigurationException('ODOO_URL is not set.');
        }

        // API keys and passwords must not be sent over an unencrypted connection.
        if (!str_starts_with($this->url, 'https://') || false === filter_var($this->url, \FILTER_VALIDATE_URL)) {
            throw new OdooConfigurationException('ODOO_URL must be a valid URL that starts with https://.');
        }

        return rtrim($this->url, '/');
    }

    /**
     * @throws OdooConfigurationException
     */
    public function getDatabase(): string
    {
        if ('' === $this->database) {
            throw new OdooConfigurationException('ODOO_DATABASE is not set.');
        }

        return $this->database;
    }

    /**
     * Everything that writes calls this first. The client refuses the call too, but by then a state could have changed or
     * the AI could have been asked.
     *
     * @throws OdooWritingDisabledException
     */
    public function requireWriting(): void
    {
        if (!$this->isWritingEnabled) {
            throw new OdooWritingDisabledException('Writing to Odoo is switched off.');
        }
    }

    /**
     * The address of a record for the browser.
     *
     * @throws OdooConfigurationException
     */
    public function getRecordUrl(string $model, int $id): string
    {
        return \sprintf('%s/odoo/%s/%d', $this->getBaseUrl(), $model, $id);
    }

    /**
     * The download of an attachment for the browser. It needs a login in Odoo.
     *
     * @throws OdooConfigurationException
     */
    public function getDownloadUrl(int $attachmentId): string
    {
        return \sprintf('%s/web/content/%d?download=true', $this->getBaseUrl(), $attachmentId);
    }
}
