<?php

declare(strict_types=1);

namespace App\Exception\Odoo;

/**
 * The API key belongs to another Odoo user.
 */
final class OdooForeignKeyException extends OdooException
{
}
