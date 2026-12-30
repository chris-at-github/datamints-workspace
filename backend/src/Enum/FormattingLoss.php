<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Formatting of a description that Markdown cannot keep.
 */
enum FormattingLoss: string
{
    case Color = 'color';
    case FontSize = 'font_size';
    case Alignment = 'alignment';
    case Underline = 'underline';
    // Subscript and superscript.
    case Script = 'script';
    // The table stays, but e.g. without merged cells or lists in cells.
    case Table = 'table';
    // The image stays, but in its original size.
    case ImageLayout = 'image_layout';
    // Everything else, e.g. videos, buttons or banners.
    case Other = 'other';
}
