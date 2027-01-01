<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

/**
 * The stage the ticket gets with a note, if the user has confirmed one.
 */
final readonly class NotePostingRequest
{
    public function __construct(
        public ?ChosenStage $stage = null,
    ) {
    }
}
