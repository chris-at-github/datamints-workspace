<?php

declare(strict_types=1);

namespace App\Exception\Odoo;

/**
 * Odoo answered with an error, e.g. missing access rights or an unknown field.
 */
final class OdooRequestException extends OdooException
{
}
