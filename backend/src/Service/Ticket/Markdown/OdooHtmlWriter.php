<?php

declare(strict_types=1);

namespace App\Service\Ticket\Markdown;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
use League\CommonMark\Extension\DefaultAttributes\DefaultAttributesExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\TaskList\TaskListExtension;
use League\CommonMark\Extension\TaskList\TaskListItemMarker;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Parser\MarkdownParser;

/**
 * Writes texts as the HTML the editor of Odoo uses itself, so they stay editable there.
 */
final readonly class OdooHtmlWriter
{
    private const string RAW_TEXT_HEADING = 'Anforderung durch Kunden';

    private MarkdownConverter $converter;

    public function __construct()
    {
        $environment = new Environment([
            // HTML in the text is shown as text.
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 50,
            // Notes and emails rely on their line breaks, Markdown would join the lines.
            'renderer' => ['soft_break' => "<br>\n"],
            // Without these classes a table has no borders in Odoo.
            'default_attributes' => [Table::class => ['class' => 'table table-bordered o_table']],
        ]);
        $listRenderer = new OdooListRenderer();

        $environment
            ->addExtension(new CommonMarkCoreExtension())
            ->addExtension(new AutolinkExtension())
            ->addExtension(new StrikethroughExtension())
            ->addExtension(new TableExtension())
            ->addExtension(new TaskListExtension())
            ->addExtension(new DefaultAttributesExtension())
            ->addRenderer(ListBlock::class, $listRenderer, 10)
            ->addRenderer(ListItem::class, $listRenderer, 10)
            ->addRenderer(TaskListItemMarker::class, $listRenderer, 10);

        $this->converter = new MarkdownConverter($environment);
    }

    public function parse(string $markdown): Document
    {
        return new MarkdownParser($this->converter->getEnvironment())->parse(trim($markdown));
    }

    public function fromMarkdown(string $markdown): string
    {
        return trim($this->converter->convert(trim($markdown))->getContent());
    }

    /**
     * The raw text below a heading. It is not read as Markdown, because an email can contain "*" or "#". Several empty
     * lines become one paragraph break, so emails do not leave large gaps.
     */
    public function fromRawText(string $rawText): string
    {
        $lines = array_map(trim(...), explode("\n", str_replace(["\r\n", "\r"], "\n", $rawText)));
        $paragraphs = array_filter(array_map(trim(...), explode("\n\n", implode("\n", $lines))), static fn (string $paragraph): bool => '' !== $paragraph);

        return '<h2>'.self::RAW_TEXT_HEADING.'</h2>'.implode('', array_map(
            static fn (string $paragraph): string => '<p>'.str_replace("\n", '<br>', htmlspecialchars($paragraph, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5)).'</p>',
            $paragraphs,
        ));
    }
}
