<?php

declare(strict_types=1);

namespace App\Service\Ticket\Markdown;

use App\Exception\ApiProblemException;
use App\Service\Odoo\OdooConfiguration;
use Symfony\Component\HttpFoundation\Response;

/**
 * Puts the tokens back that ClaudeTextCleaner took out of the links, before a text of Claude goes to Odoo.
 */
final readonly class TicketLinkRestorer
{
    // The target of a link or image, or an absolute address in the text. Brackets only in pairs, they could end the link.
    private const string ADDRESS = '~(?<=\]\()<?[^\s<>"()]*+(?:\([^\s<>"()]*+\)[^\s<>"()]*+)*+|https?://[^\s<>"()\[\]]++(?:\([^\s<>"()\[\]]*+\)[^\s<>"()\[\]]*+)*+~iu';

    // Marks of Markdown and the punctuation of a sentence are not part of an address in the text.
    private const string END = '*_~.,;:!?\'';

    public function __construct(
        private ClaudeTextCleaner $cleaner,
        private OdooConfiguration $configuration,
    ) {
    }

    /**
     * Whether the text has an image or file that the text it replaces does not have.
     */
    public function hasNewFile(string $text, string $source): bool
    {
        $originals = $this->findOriginals($source);

        return array_any($this->findAddresses($text), fn (string $address): bool => !isset($originals[$address]) && $this->isFileAddress($address));
    }

    /**
     * @param string       $text   Markdown of Claude
     * @param string       $source the text it replaces, as Markdown with its tokens
     * @param list<string> $others further texts of the ticket, only for images and files: the token of any other link could
     *                             open something its new readers must not see
     *
     * @throws ApiProblemException if a link would stay without the token it needs
     */
    public function restore(string $text, string $source, array $others = []): string
    {
        $originals = $this->findOriginals($source);
        $otherOriginals = $this->findOriginals(implode("\n\n", $others));
        $counts = array_count_values($this->findAddresses($text));
        $positions = [];

        return $this->replaceAddresses($text, function (string $address) use ($originals, $otherOriginals, $counts, &$positions): string {
            $candidates = $originals[$address] ?? ($this->isFileAddress($address) ? $otherOriginals[$address] ?? [] : []);

            if ([] === $candidates) {
                return $this->isFileAddress($address) && $this->cleaner->cleanAddress($address) === $address ? throw $this->createException($address) : $address;
            }

            if (1 === \count(array_unique($candidates))) {
                return $candidates[0];
            }

            // The same address with different tokens: they stay in their order, as long as none was added or removed.
            if (\count($candidates) !== $counts[$address]) {
                throw $this->createException($address);
            }

            $positions[$address] ??= 0;

            return $candidates[$positions[$address]++];
        });
    }

    /**
     * @return array<string, list<string>> addresses in their order, by the address Claude reads
     */
    private function findOriginals(string $source): array
    {
        $originals = [];

        foreach ($this->findAddresses($source) as $address) {
            $originals[$this->cleaner->cleanAddress($address)][] = $address;
        }

        return $originals;
    }

    /**
     * @return list<string>
     */
    private function findAddresses(string $text): array
    {
        $addresses = [];
        $this->replaceAddresses($text, static function (string $address) use (&$addresses): string {
            $addresses[] = $address;

            return $address;
        });

        return $addresses;
    }

    /**
     * @param \Closure(string): string $replace
     */
    private function replaceAddresses(string $text, \Closure $replace): string
    {
        return preg_replace_callback(self::ADDRESS, static function (array $match) use ($replace): string {
            $address = rtrim($match[0], self::END);

            return '' === $address ? $match[0] : $replace($address).substr($match[0], \strlen($address));
        }, $text) ?? throw new \RuntimeException('The links could not be read: '.preg_last_error_msg());
    }

    /**
     * Images and files in Odoo only open with a token. All other links work without one, or are nothing to pass on.
     */
    private function isFileAddress(string $address): bool
    {
        $path = str_starts_with($address, $this->configuration->getBaseUrl()) ? substr($address, \strlen($this->configuration->getBaseUrl())) : $address;

        return 1 === preg_match('~^/?web/(?:image|content)\b~', ltrim($path, '<'));
    }

    private function createException(string $address): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'link_not_restorable', \sprintf('The link %s cannot be used, the ticket does not have exactly this one. Leave it out or keep the links as they are.', $address));
    }
}
