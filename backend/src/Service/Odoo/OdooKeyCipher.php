<?php

declare(strict_types=1);

namespace App\Service\Odoo;

use App\Exception\Odoo\OdooConfigurationException;
use App\Exception\Odoo\OdooKeyDecryptionException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Encrypts the Odoo API keys for the database. An encrypted key can only be decrypted for the user it was made for.
 */
final readonly class OdooKeyCipher
{
    public function __construct(
        #[Autowire(env: 'ODOO_KEY_ENCRYPTION_KEY')]
        #[\SensitiveParameter]
        private string $encodedKey,
    ) {
    }

    public function encrypt(#[\SensitiveParameter] string $apiKey, int $odooUserId): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        return base64_encode($nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($apiKey, (string) $odooUserId, $nonce, $this->getKey()));
    }

    /**
     * @throws OdooKeyDecryptionException
     */
    public function decrypt(string $encrypted, int $odooUserId): string
    {
        $decoded = (string) base64_decode($encrypted, true);
        $nonce = substr($decoded, 0, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ciphertext = substr($decoded, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        // libsodium throws for a truncated value.
        $apiKey = \strlen($ciphertext) >= \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES
            ? sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, (string) $odooUserId, $nonce, $this->getKey())
            : false;

        if (false === $apiKey) {
            throw new OdooKeyDecryptionException('The stored Odoo API key cannot be decrypted.');
        }

        return $apiKey;
    }

    private function getKey(): string
    {
        $key = base64_decode($this->encodedKey, true);

        if (false === $key || \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES !== \strlen($key)) {
            throw new OdooConfigurationException('ODOO_KEY_ENCRYPTION_KEY must be a Base64 value of 32 bytes.');
        }

        return $key;
    }
}
