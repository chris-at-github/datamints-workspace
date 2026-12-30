<?php

declare(strict_types=1);

namespace App\Service\Ticket\Markdown;

use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\HtmlConverter;

/**
 * Reads HTML of Odoo as Markdown, the way back of OdooHtmlWriter.
 */
final readonly class OdooMarkdownReader
{
    // Marks the converter sets to be safe, and what is easier to read. HTML is text for the writer, so it needs no marks.
    private const array SIMPLIFICATIONS = [
        '~&amp;(?!#?\w+;)~' => '&',
        '~&lt;~' => '<',
        '~&gt;~' => '>',
        '~(?<=[\p{L}\p{N}])\\\\_(?=[\p{L}\p{N}])~u' => '_',
        '~<(https?://[^>\s]+)>~' => '$1',
        '~\n\s*\n\n~' => "\n\n",
    ];

    private HtmlConverter $converter;

    public function __construct(
        private OdooHtmlNormalizer $normalizer,
        private OdooHtmlWriter $writer,
    ) {
        $this->converter = new HtmlConverter([
            'header_style' => 'atx',
            // OdooHtmlWriter keeps line breaks.
            'hard_break' => true,
            'strip_tags' => true,
            'strip_placeholder_links' => true,
        ]);
        $this->converter->getEnvironment()->addConverter(new TableConverter());
        $this->converter->getEnvironment()->addConverter(new TagConverter());
    }

    public function toMarkdown(string $html): string
    {
        $markdown = trim($this->converter->convert($this->normalizer->normalize($html)));

        if ('' === $markdown) {
            return '';
        }

        $written = $this->writer->fromMarkdown($markdown);

        foreach (self::SIMPLIFICATIONS as $pattern => $replacement) {
            $simplified = (string) preg_replace($pattern, $replacement, $markdown);

            // Some of them are needed, e.g. in a text about HTML entities or in code.
            if ($simplified !== $markdown && $this->writer->fromMarkdown($simplified) === $written) {
                $markdown = $simplified;
            }
        }

        return $markdown;
    }
}
