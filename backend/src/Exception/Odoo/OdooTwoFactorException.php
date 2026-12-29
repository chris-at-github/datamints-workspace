<?php

declare(strict_types=1);

namespace App\Exception\Odoo;

/**
 * Odoo asks for a second factor, which the login does not support.
 */
final class OdooTwoFactorException extends OdooException
{
}
