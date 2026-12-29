<?php

declare(strict_types=1);

namespace App\Exception\Odoo;

/**
 * The user is no internal Odoo user, e.g. a customer with access to the portal.
 */
final class OdooExternalUserException extends OdooException
{
}
