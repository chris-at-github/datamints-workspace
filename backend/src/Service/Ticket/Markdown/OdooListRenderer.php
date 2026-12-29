<?php

declare(strict_types=1);

namespace App\Service\Ticket\Markdown;

use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
use League\CommonMark\Extension\TaskList\TaskListItemMarker;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/**
 * Writes lists like the editor of Odoo, so checklists stay checkable there: a checklist has the class "o_checklist", a
 * checked item "o_checked". A nested list follows the text of its item, which is wrapped in a <div>.
 */
final class OdooListRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string|\Stringable
    {
        return match (true) {
            $node instanceof ListBlock => $this->renderList($node, $childRenderer),
            $node instanceof ListItem => $this->renderItem($node, $childRenderer),
            // The class of the item replaces the checkbox.
            $node instanceof TaskListItemMarker => '',
            default => throw new \InvalidArgumentException(\sprintf('Unexpected node "%s".', $node::class)),
        };
    }

    private function renderList(ListBlock $list, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        $isChecklist = array_any([...$list->children()], fn (Node $item): bool => $this->findMarker($item) instanceof TaskListItemMarker);
        $attributes = [];

        if ($isChecklist) {
            $attributes['class'] = 'o_checklist';
        } elseif (ListBlock::TYPE_ORDERED === $list->getListData()->type && 1 !== ($list->getListData()->start ?? 1)) {
            $attributes['start'] = (string) $list->getListData()->start;
        }

        return new HtmlElement(
            ListBlock::TYPE_ORDERED === $list->getListData()->type && !$isChecklist ? 'ol' : 'ul',
            $attributes,
            $childRenderer->renderNodes($list->children()),
        );
    }

    private function renderItem(ListItem $item, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        $texts = [];
        $nestedLists = [];

        foreach ($item->children() as $child) {
            if ($child instanceof ListBlock) {
                $nestedLists[] = $child;
            } else {
                // Paragraphs would add margins inside the item.
                $texts[] = trim($childRenderer->renderNodes($child instanceof Paragraph ? $child->children() : [$child]));
            }
        }

        $text = implode('<br>', $texts);
        $classes = [];

        if (true === $this->findMarker($item)?->isChecked()) {
            $classes = [] === $nestedLists ? ['o_checked'] : ['o_checked', 'o_checked_has_nested_list'];
        }

        return new HtmlElement(
            'li',
            [] === $classes ? [] : ['class' => implode(' ', $classes)],
            [] === $nestedLists ? $text : '<div>'.$text.'</div>'.$childRenderer->renderNodes($nestedLists),
        );
    }

    private function findMarker(Node $item): ?TaskListItemMarker
    {
        $marker = $item->firstChild()?->firstChild();

        return $marker instanceof TaskListItemMarker ? $marker : null;
    }
}
