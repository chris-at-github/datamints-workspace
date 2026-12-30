<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * PHP locks the session for the whole request, so every other request of the user would wait for a slow one.
 */
final readonly class SessionReleaser
{
    public function release(Request $request): void
    {
        $request->getSession()->save();
        // Otherwise the firewall writes the login into the session again at the end, even if the user signed out meanwhile.
        $request->attributes->remove('_security_firewall_run');
    }
}
