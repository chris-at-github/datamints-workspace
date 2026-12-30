<?php

declare(strict_types=1);

namespace App\Service\Ticket\Markdown;

use App\Enum\FormattingLoss;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;

/**
 * Names the formatting that gets lost when HTML of Odoo is edited as Markdown. Everything it does not know counts as a
 * loss, so new elements of Odoo do not disappear silently. Layout of pasted emails, e.g. margins, does not count.
 */
final readonly class FormattingLossDetector
{
    // Markdown has them, or they have no look of their own.
    private const array KEPT_ELEMENTS = [
        'a', 'abbr', 'address', 'article', 'aside', 'b', 'blockquote', 'br', 'center', 'code', 'col', 'colgroup', 'dd', 'del', 'div', 'dl', 'dt', 'em', 'font', 'footer',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'i', 'img', 'label', 'li', 'link', 'main', 'meta', 'nav', 'o:p', 'ol', 'p', 'pre', 's', 'script', 'section', 'small',
        'span', 'strike', 'strong', 'style', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'title', 'tr', 'tt', 'ul', 'wbr',
    ];

    private const string DEFAULT_VALUES = 'inherit|initial|unset|normal|medium|auto|transparent|currentcolor|windowtext|start|left|none|black|#000|#000000|rgb\(0, ?0, ?0\)|rgba\(0, ?0, ?0, ?[01]\)';
    private const string WHITE = 'white|#fff|#ffffff|rgb\(255, ?255, ?255\)';

    private const array STYLES = [
        '~(?:^|;)\s*color\s*:\s*+(?!(?:'.self::DEFAULT_VALUES.')\s*(?:!important\s*)?(?:;|$))~' => FormattingLoss::Color,
        '~(?:^|;)\s*background(?:-color)?\s*:\s*+(?!(?:'.self::DEFAULT_VALUES.'|'.self::WHITE.')\s*(?:!important\s*)?(?:;|$))~' => FormattingLoss::Color,
        '~(?:^|;)\s*font-size\s*:\s*+(?!(?:'.self::DEFAULT_VALUES.')\s*(?:;|$))~' => FormattingLoss::FontSize,
        '~(?:^|;)\s*text-align\s*:\s*+(?!(?:'.self::DEFAULT_VALUES.')\s*(?:;|$))~' => FormattingLoss::Alignment,
    ];

    // Classes of the editor of Odoo.
    private const array CLASSES = [
        '~^(?:text|bg)-(?:o-|primary|secondary|success|info|warning|danger|light|dark|white|muted|black|gradient|\d)~' => FormattingLoss::Color,
        '~^(?:display-\d|h\d-fs|o_small-fs|base-fs|lead|small)~' => FormattingLoss::FontSize,
        '~^text-(?:center|end|right|justify)$~' => FormattingLoss::Alignment,
        '~^(?:btn|alert|o_editor_banner|o_text_columns|fa)$~' => FormattingLoss::Other,
    ];

    /**
     * @return list<FormattingLoss>
     */
    public function detect(string $html): array
    {
        $body = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, \LIBXML_NOERROR, 'UTF-8')->body;
        $losses = [];

        foreach ($body?->querySelectorAll('*') ?? [] as $element) {
            foreach ($this->detectInElement($element) as $loss) {
                $losses[$loss->value] = $loss;
            }
        }

        // Always in the same order.
        return array_values(array_filter(FormattingLoss::cases(), static fn (FormattingLoss $loss): bool => isset($losses[$loss->value])));
    }

    /**
     * @return list<FormattingLoss>
     */
    private function detectInElement(Element $element): array
    {
        $style = strtolower((string) $element->getAttribute('style'));
        $losses = [
            ...$this->match(self::STYLES, [$style]),
            ...$this->match(self::CLASSES, explode(' ', (string) $element->getAttribute('class'))),
        ];

        if ($element->hasAttribute('data-embedded') || $element->hasAttribute('data-oe-model')) {
            $losses[] = FormattingLoss::Other;
        }

        $losses[] = match (true) {
            'u' === $element->localName, 'ins' === $element->localName => FormattingLoss::Underline,
            // A link is underlined anyway.
            1 === preg_match('~text-decoration[a-z-]*\s*:[^;]*underline~', $style) && !$element->closest('a') instanceof Element => FormattingLoss::Underline,
            'sub' === $element->localName, 'sup' === $element->localName => FormattingLoss::Script,
            'center' === $element->localName => FormattingLoss::Alignment,
            'font' === $element->localName && $element->hasAttribute('size') => FormattingLoss::FontSize,
            'font' === $element->localName && $element->hasAttribute('color') => FormattingLoss::Color,
            'table' === $element->localName => $this->isSimpleTable($element) ? null : FormattingLoss::Table,
            'img' === $element->localName => $this->hasLayout($element) ? FormattingLoss::ImageLayout : null,
            !\in_array($element->localName, self::KEPT_ELEMENTS, true) => FormattingLoss::Other,
            default => null,
        };

        return array_values(array_filter($losses));
    }

    /**
     * @param array<string, FormattingLoss> $patterns
     * @param list<string>                  $values
     *
     * @return list<FormattingLoss>
     */
    private function match(array $patterns, array $values): array
    {
        return array_values(array_filter(
            $patterns,
            static fn (string $pattern): bool => array_any($values, static fn (string $value): bool => 1 === preg_match($pattern, $value)),
            \ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * One header row, then rows with as many cells, and only a line of text in each of them.
     */
    private function isSimpleTable(Element $table): bool
    {
        if ($table->querySelector('table, caption, [colspan]:not([colspan="1"]), [rowspan]:not([rowspan="1"])') instanceof Element) {
            return false;
        }

        $rows = iterator_to_array($table->querySelectorAll('tr'), false);
        $header = array_shift($rows);

        if (!$header instanceof Element || !$this->hasOnlyCells($header, 'th')) {
            return false;
        }

        return array_all($rows, fn (Element $row): bool => $row->childElementCount === $header->childElementCount && $this->hasOnlyCells($row, 'td'))
            && array_all(iterator_to_array($table->querySelectorAll('td, th'), false), $this->isSingleLine(...));
    }

    private function hasOnlyCells(Element $row, string $tag): bool
    {
        return $row->childElementCount > 0 && array_all(
            iterator_to_array($row->childNodes, false),
            static fn (Node $cell): bool => !$cell instanceof Element || $tag === $cell->localName,
        );
    }

    private function isSingleLine(Element $cell): bool
    {
        // The editor writes "<p><br></p>" into empty cells.
        if ('' === trim((string) $cell->textContent)) {
            return true;
        }

        return !$cell->querySelector('br, ul, ol, h1, h2, h3, h4, h5, h6, blockquote, pre, hr') instanceof Element
            && $cell->querySelectorAll('p, div')->length <= 1;
    }

    private function hasLayout(Element $image): bool
    {
        return array_any(['style', 'width', 'height'], static fn (string $attribute): bool => $image->hasAttribute($attribute));
    }
}
