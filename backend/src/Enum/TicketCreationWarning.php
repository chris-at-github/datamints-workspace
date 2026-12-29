<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What could not be completed after the ticket was created.
 */
enum TicketCreationWarning: string
{
    case SaleLineMissing = 'sale_line_missing';
    // The subtask does not show in the views of the project.
    case NotInProjectViews = 'not_in_project_views';
}
