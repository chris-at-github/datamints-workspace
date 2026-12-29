<?php

declare(strict_types=1);

namespace App\Enum;

enum OdooKeyStatus: string
{
    case Missing = 'missing';
    case Valid = 'valid';
    // Odoo no longer accepts the key, e.g. because it has expired.
    case Rejected = 'rejected';
}
