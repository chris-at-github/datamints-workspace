<?php

declare(strict_types=1);

namespace App\Exception\Odoo;

/**
 * The API key is empty or contains invalid characters, no request was sent.
 */
final class OdooMalformedKeyException extends OdooException
{
}
