<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Stages with a meaning for the workspace. Teams and projects have stages of their own, so they are found by name.
 */
enum KnownStage: string
{
    case InProgress = 'in_progress';
    case Acceptance = 'acceptance';
    case Waiting = 'waiting';
    case Done = 'done';

    public function getOdooName(): string
    {
        return match ($this) {
            self::InProgress => 'In Bearbeitung',
            self::Acceptance => 'Zur Abnahme',
            self::Waiting => 'Warten auf Kundeninfo',
            self::Done => 'Erledigt',
        };
    }

    /**
     * The completion in percent a ticket has in this stage at least.
     */
    public function getMinCompletion(): int
    {
        return match ($this) {
            self::InProgress => 10,
            self::Acceptance => 90,
            self::Waiting => 0,
            self::Done => 100,
        };
    }
}
