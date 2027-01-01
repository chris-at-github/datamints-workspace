<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Who changes a draft besides its author.
 */
enum DraftEditor: string
{
    case Ai = 'ai';
    // Claude Code, through MCP.
    case Assistant = 'assistant';
}
