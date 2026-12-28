<?php

declare(strict_types=1);

namespace App\Exception\Odoo;

/**
 * Odoo did not answer, e.g. because of a network error or the time limit.
 */
final class OdooUnreachableException extends OdooException
{
}
