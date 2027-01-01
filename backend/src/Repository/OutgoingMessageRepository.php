<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OutgoingMessage;
use App\Entity\User;

interface OutgoingMessageRepository
{
    /**
     * Reads the message again and locks it until the end of the transaction.
     */
    public function lockOneOfUser(User $user, int $id): ?OutgoingMessage;
}
