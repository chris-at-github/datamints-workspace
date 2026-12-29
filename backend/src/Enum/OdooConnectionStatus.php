<?php

declare(strict_types=1);

namespace App\Enum;

enum OdooConnectionStatus: string
{
    case Connected = 'connected';
    case KeyMissing = 'key_missing';
    case KeyRejected = 'key_rejected';
    case Unreachable = 'unreachable';
}
