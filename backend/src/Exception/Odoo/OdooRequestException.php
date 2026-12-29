<?php

declare(strict_types=1);

namespace App\Exception\Odoo;

/**
 * The answer is not one of Odoo or cannot be used, e.g. the error page of a gateway.
 */
final class OdooRequestException extends OdooException
{
}
