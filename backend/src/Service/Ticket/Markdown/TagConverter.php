<?php

declare(strict_types=1);

namespace App\Service\Ticket\Markdown;

use League\HTMLToMarkdown\Converter\ConverterInterface;
use League\HTMLToMarkdown\ElementInterface;

/**
 * Markdown for the elements the library does not know. OdooHtmlNormalizer only leaves <del> and checkboxes of them.
 */
final readonly class TagConverter implements ConverterInterface
{
    public function convert(ElementInterface $element): string
    {
        if ('input' === $element->getTagName()) {
            return '' === $element->getAttribute('checked') ? '[ ] ' : '[x] ';
        }

        $text = $element->getValue();
        $trimmed = trim($text);

        // Spaces inside the marks would make them plain text.
        return '' === $trimmed ? $text : str_replace($trimmed, '~~'.$trimmed.'~~', $text);
    }

    public function getSupportedTags(): array
    {
        return ['del', 'input'];
    }
}
