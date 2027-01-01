<?php

declare(strict_types=1);

namespace App\Service\Ticket\Message;

use App\Service\Ticket\Markdown\OdooHtmlWriter;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\ThematicBreak;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\Strikethrough\Strikethrough;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Extension\TaskList\TaskListItemMarker;

/**
 * A message goes out as an email, so its formatting stays simple: paragraphs, lists, bold, italic and links.
 */
final readonly class MessageFormat
{
    private const array FORBIDDEN = [
        Heading::class => 'headings',
        Table::class => 'tables',
        Code::class => 'code',
        FencedCode::class => 'code',
        IndentedCode::class => 'code',
        BlockQuote::class => 'quotes',
        Image::class => 'images',
        TaskListItemMarker::class => 'checklists',
        ThematicBreak::class => 'lines',
        Strikethrough::class => 'strikethrough',
        HtmlBlock::class => 'HTML',
        HtmlInline::class => 'HTML',
    ];

    public function __construct(
        private OdooHtmlWriter $htmlWriter,
    ) {
    }

    /**
     * @return list<string> names of the formatting a message cannot have
     */
    public function findForbidden(string $markdown): array
    {
        $found = [];

        foreach ($this->htmlWriter->parse($markdown)->iterator() as $node) {
            $name = self::FORBIDDEN[$node::class] ?? null;

            if (null !== $name && !\in_array($name, $found, true)) {
                $found[] = $name;
            }
        }

        return $found;
    }
}
