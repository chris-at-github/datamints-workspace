<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Makes HTML from Odoo safe for the browser: it contains texts and emails of customers. Keeps text formatting, lists,
 * tables and links, everything else only leaves its text.
 */
final readonly class OdooHtmlCleaner
{
    private const array PLAIN_ELEMENTS = [
        'p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'sub', 'sup', 'code', 'pre', 'blockquote',
        'div', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr',
    ];

    // Their content is no text for the reader.
    private const array DROPPED_ELEMENTS = ['head', 'title', 'script', 'style', 'template', 'noscript', 'iframe', 'object', 'svg', 'math', 'textarea', 'select', 'button'];

    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig())
            ->defaultAction(HtmlSanitizerAction::Block)
            // The default of 20,000 characters would cut long emails.
            ->withMaxInputLength(2_000_000)
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowElement('a', ['href', 'title'])
            ->allowElement('ul', ['class'])
            ->allowElement('ol', ['start'])
            ->allowElement('li', ['class'])
            ->allowElement('td', ['colspan', 'rowspan'])
            ->allowElement('th', ['colspan', 'rowspan'])
            ->forceAttribute('a', 'target', '_blank')
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withAttributeSanitizer(new ChecklistClassSanitizer());

        foreach (self::PLAIN_ELEMENTS as $element) {
            $config = $config->allowElement($element);
        }

        foreach (self::DROPPED_ELEMENTS as $element) {
            $config = $config->dropElement($element);
        }

        $this->sanitizer = new HtmlSanitizer($config);
    }

    /**
     * Returns an empty text if the HTML has no visible content, e.g. "<p><br></p>" of an emptied field.
     */
    public function clean(string $html): string
    {
        $clean = $this->sanitizer->sanitize($html);
        $text = html_entity_decode(strip_tags($clean), \ENT_QUOTES | \ENT_HTML5);

        return 1 === preg_match('/[^\s\x{00A0}\x{200B}\x{FEFF}]/u', $text) ? $clean : '';
    }
}
