<?php

declare(strict_types=1);

namespace App\Service\Ticket\Markdown;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Turns the ways Odoo and emails write the same thing into the one the Markdown converter understands.
 */
final readonly class OdooHtmlNormalizer
{
    private const string BLOCKS = 'p, div, ul, ol, h1, h2, h3, h4, h5, h6, blockquote, pre';

    public function normalize(string $html): string
    {
        $document = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, \LIBXML_NOERROR, 'UTF-8');
        $body = $document->body;

        if (!$body instanceof Element) {
            return '';
        }

        $this->each($body, 'script, style, title, input', static fn (Element $element) => $element->remove());
        $this->each($body, '[style]', $this->replaceStyles(...));
        $this->each($body, 's, strike', fn (Element $element) => $this->rename($element, 'del'));
        // The editor of Odoo puts a nested list into an item of its own, next to the one it belongs to.
        $this->each($body, 'li.oe-nested', $this->moveIntoPreviousItem(...));
        $this->each($body, 'li', $this->simplifyItem(...));
        $this->each($body, 'td, th', $this->simplifyCell(...));

        return $body->innerHTML;
    }

    /**
     * @param \Closure(Element): mixed $change
     */
    private function each(Element $root, string $selector, \Closure $change): void
    {
        foreach (iterator_to_array($root->querySelectorAll($selector)) as $element) {
            $change($element);
        }
    }

    private function replaceStyles(Element $element): void
    {
        $style = strtolower((string) $element->getAttribute('style'));
        $tags = array_keys(array_filter([
            'strong' => 1 === preg_match('~font-weight\s*:\s*(bold|[6-9]00)~', $style),
            'em' => 1 === preg_match('~font-style\s*:\s*italic~', $style),
            'del' => 1 === preg_match('~text-decoration[a-z-]*\s*:[^;]*line-through~', $style),
        ]));

        // Marks around blocks would be no valid Markdown.
        if ([] === $tags || !\in_array($element->localName, ['span', 'font'], true) || $element->querySelector(self::BLOCKS) instanceof Element) {
            return;
        }

        foreach ($tags as $tag) {
            if (!$element->closest($tag) instanceof Element) {
                $this->wrapContent($element, $tag);
            }
        }
    }

    private function wrapContent(Element $element, string $tag): void
    {
        $wrapper = $this->create($element, $tag);
        $wrapper->append(...iterator_to_array($element->childNodes));
        $element->append($wrapper);
    }

    private function rename(Element $element, string $tag): void
    {
        $renamed = $this->create($element, $tag);
        $renamed->append(...iterator_to_array($element->childNodes));
        $element->replaceWith($renamed);
    }

    private function moveIntoPreviousItem(Element $item): void
    {
        $previous = $item->previousElementSibling;

        if ('li' === $previous?->localName) {
            $previous->append(...iterator_to_array($item->childNodes));
            $item->remove();
        } else {
            $item->classList->remove('oe-nested');
        }
    }

    /**
     * Blocks inside of items would become paragraphs with large gaps, Odoo shows them as lines.
     */
    private function simplifyItem(Element $item): void
    {
        $this->unwrapBlocks($item, 'br');

        if ($item->parentElement?->classList->contains('o_checklist') ?? false) {
            $checkbox = $this->create($item, 'input');

            if ($item->classList->contains('o_checked')) {
                $checkbox->setAttribute('checked', 'checked');
            }

            $item->prepend($checkbox);
        }
    }

    /**
     * A cell of a Markdown table is a single line.
     */
    private function simplifyCell(Element $cell): void
    {
        $this->each($cell, 'br', static fn (Element $break) => $break->replaceWith(' '));
        $this->each($cell, 'li, tr', static fn (Element $row) => $row->after(' '));
        $this->each($cell, 'input', static fn (Element $checkbox) => $checkbox->replaceWith($checkbox->hasAttribute('checked') ? '[x] ' : '[ ] '));
        $this->each($cell, 'ul, ol, li, table, thead, tbody, tfoot, tr, td, th, h1, h2, h3, h4, h5, h6, blockquote, pre', $this->unwrap(...));
        $this->unwrapBlocks($cell, null);
    }

    /**
     * Replaces <p> and <div> by their content, separated by a line break or a space.
     */
    private function unwrapBlocks(Element $parent, ?string $separator): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if (!$child instanceof Element || !\in_array($child->localName, ['p', 'div'], true)) {
                continue;
            }

            // Only between two texts, a list starts on its own line anyway.
            if ($this->findText($child->nextSibling) instanceof Node && !$this->isList($this->findText($child->nextSibling))) {
                $child->after(null === $separator ? ' ' : $this->create($parent, $separator));
            }

            $this->unwrapBlocks($child, $separator);
            $this->unwrap($child);
        }
    }

    private function findText(?Node $node): ?Node
    {
        while ($node instanceof Text && '' === trim((string) $node->textContent)) {
            $node = $node->nextSibling;
        }

        return $node;
    }

    private function isList(?Node $node): bool
    {
        return $node instanceof Element && \in_array($node->localName, ['ul', 'ol'], true);
    }

    private function unwrap(Element $element): void
    {
        $element->replaceWith(...iterator_to_array($element->childNodes));
    }

    private function create(Element $context, string $tag): Element
    {
        return $context->ownerDocument?->createElement($tag) ?? throw new \LogicException('The element belongs to no document.');
    }
}
