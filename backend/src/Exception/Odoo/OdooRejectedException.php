<?php

declare(strict_types=1);

namespace App\Exception\Odoo;

/**
 * Odoo itself reported an error, e.g. missing access rights. It rolled the call back, so nothing was changed.
 */
final class OdooRejectedException extends OdooException
{
    public function __construct(string $message, int $status, public readonly string $reason)
    {
        parent::__construct($message, $status);
    }
}
