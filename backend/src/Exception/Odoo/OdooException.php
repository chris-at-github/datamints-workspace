<?php

declare(strict_types=1);

namespace App\Exception\Odoo;

/**
 * Base of all Odoo errors. Messages never contain the API key.
 */
abstract class OdooException extends \RuntimeException
{
}
