<?php

declare(strict_types=1);

namespace App\Exception\Odoo;

/**
 * The stored API key cannot be decrypted, e.g. because the encryption key was changed.
 */
final class OdooKeyDecryptionException extends OdooException
{
}
