<?php

declare(strict_types=1);

namespace App\Enum;

enum TicketType: string
{
    case Helpdesk = 'helpdesk';
    // A project task or a subtask.
    case Project = 'project';

    public function getModel(): string
    {
        return match ($this) {
            self::Helpdesk => 'helpdesk.ticket',
            self::Project => 'project.task',
        };
    }

    /**
     * The model of the helpdesk team or project a ticket belongs to.
     */
    public function getGroupModel(): string
    {
        return match ($this) {
            self::Helpdesk => 'helpdesk.team',
            self::Project => 'project.project',
        };
    }

    public function getGroupField(): string
    {
        return match ($this) {
            self::Helpdesk => 'team_id',
            self::Project => 'project_id',
        };
    }
}
