<?php

declare(strict_types=1);

namespace App\Exception\Odoo;

/**
 * This instance may only read from Odoo. Nothing was sent.
 */
final class OdooWritingDisabledException extends OdooException
{
}
