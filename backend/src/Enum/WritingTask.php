<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What Claude can write, each with rules of its own in prompts/claude/.
 */
enum WritingTask: string
{
    case Note = 'note';
    case Change = 'change';
    case Subtask = 'subtask';
    case Draft = 'draft';
    case Message = 'message';
}
