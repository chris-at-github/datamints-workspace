<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps the classes that make a list a checklist in Odoo, others could match styles of the application.
 */
final readonly class ChecklistClassSanitizer implements AttributeSanitizerInterface
{
    private const array CLASSES = ['o_checklist', 'o_checked'];

    public function getSupportedElements(): array
    {
        return ['ul', 'li'];
    }

    public function getSupportedAttributes(): array
    {
        return ['class'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $classes = array_intersect(explode(' ', $value), self::CLASSES);

        return [] === $classes ? null : implode(' ', $classes);
    }
}
