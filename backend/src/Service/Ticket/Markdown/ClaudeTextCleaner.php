<?php

declare(strict_types=1);

namespace App\Service\Ticket\Markdown;

/**
 * Takes out of a Markdown text what Claude must not see or does not need: secrets in links and invisible padding.
 *
 * Only for texts Claude reads. A text that goes back to Odoo needs its links unchanged.
 */
final readonly class ClaudeTextCleaner
{
    // Padding of the preview line in emails: combining grapheme joiner, zero width space, byte order mark, soft hyphen.
    private const string PADDING = '\x{034F}\x{200B}\x{FEFF}\x{00AD}';

    // Zero width (non-)joiner: also used as padding, but needed in emojis and some languages.
    private const string JOINERS = '\x{200C}\x{200D}';

    // Everything up to the end of an address: absolute, or the target of a link or image.
    private const string ADDRESS = '~(?:https?://|(?<=\]\()|(?<=\]\(<))[^\s<>"]+~iu';

    private const string SECRET_NAME = '(?:token|hash|(?:[\w-]|\\\\_)*\\\\?_token)';

    // Marks of Markdown and the punctuation of a sentence end the value.
    private const string SECRET_CHARACTER = '(?:\\\\.|[^&#\s()<>\[\]"\'*`\\\\.,;:!\~]|[.,;:!\~]++(?=[^\s()<>\[\]"\'*`]))';

    public function clean(string $markdown): string
    {
        return $this->removeSecrets($this->removePadding($markdown));
    }

    /**
     * The address of a link the way Claude reads it.
     */
    public function cleanAddress(string $address): string
    {
        return $this->removeSecretsFromAddress($this->removePadding($address));
    }

    private function removePadding(string $text): string
    {
        $invisible = self::PADDING.self::JOINERS;

        return trim($this->replace([
            // At least two invisible characters with spaces between them. The look back keeps long runs fast.
            \sprintf('~(?<![\h%1$s])(?<start>^)?\h*+[%1$s]++(?:\h++[%1$s]++)++\h*+(?<end>$)?~mu', $invisible) => static fn (array $match): string => isset($match['start']) || isset($match['end']) ? '' : ' ',
            \sprintf('~(?<![%2$s])[%2$s]*+[%1$s][%3$s]*+~u', self::PADDING, self::JOINERS, $invisible) => '',
        ], $text));
    }

    private function removeSecrets(string $text): string
    {
        return $this->replace([self::ADDRESS => fn (array $match): string => $this->removeSecretsFromAddress($match[0] ?? '')], $text);
    }

    private function removeSecretsFromAddress(string $address): string
    {
        $plain = self::SECRET_NAME.'='.self::SECRET_CHARACTER.'*+';
        // An address inside a parameter, as link protection services write it.
        $encoded = self::SECRET_NAME.'(?:=|%3D)(?:(?!%26|%23)'.self::SECRET_CHARACTER.')*+';

        return $this->replace([
            // First the ones after another parameter, then the first parameter, which passes its "?" on.
            \sprintf('~&(?:amp;)?%s~iu', $plain) => '',
            \sprintf('~\?%s(?:(&)(?:amp;)?)?~iu', $plain) => static fn (array $match): string => isset($match[1]) ? '?' : '',
            \sprintf('~%%26%s~iu', $encoded) => '',
            \sprintf('~(%%3F)%s(%%26)?~iu', $encoded) => static fn (array $match): string => isset($match[1], $match[2]) ? $match[1] : '',
        ], $address);
    }

    /**
     * @param array<string, string|\Closure(array<string|null>): string> $patterns
     */
    private function replace(array $patterns, string $text): string
    {
        foreach ($patterns as $pattern => $replacement) {
            $replaced = \is_string($replacement) ? preg_replace($pattern, $replacement, $text) : preg_replace_callback($pattern, $replacement, $text, flags: \PREG_UNMATCHED_AS_NULL);

            // Rather no text than one with secrets.
            $text = $replaced ?? throw new \RuntimeException('The text could not be cleaned: '.preg_last_error_msg());
        }

        return $text;
    }
}
