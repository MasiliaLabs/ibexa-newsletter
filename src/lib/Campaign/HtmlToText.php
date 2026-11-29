<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

/**
 * The text version of a mail made of its HTML: a link keeps its address in brackets, blocks and breaks become lines, the rest of the
 * markup goes. Good enough for the part of a multipart mail that a client without HTML shows; a theme that wants better writes the
 * text template itself.
 *
 * @internal
 */
final class HtmlToText
{
    public static function convert(string $html): string
    {
        // What is not text at all.
        $text = (string) preg_replace('#<(head|style|script|title)\b[^>]*>.*?</\1>#is', '', $html);
        // What a mail client hides (the line of the preheader) is not for the text version either.
        $text = (string) preg_replace('#<(div|span|p)\b[^>]*style\s*=\s*(["\'])[^"\']*display\s*:\s*none[^"\']*\2[^>]*>.*?</\1>#is', '', $text);
        // A link keeps where it goes, unless the text of the link is the address.
        $text = (string) preg_replace_callback('#<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is', static function (array $m): string {
            $label = trim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $href = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($href === '' || str_starts_with($href, '#') || str_starts_with(strtolower($href), 'javascript:') || $label === $href) {
                return $label !== '' ? $label : $href;
            }

            return $label === '' ? $href : $label.' ('.$href.')';
        }, $text);
        $text = (string) preg_replace('#<li\b[^>]*>#i', "\n- ", $text);
        $text = (string) preg_replace('#<br\s*/?>#i', "\n", $text);
        $text = (string) preg_replace('#</(p|div|h[1-6]|tr|table|ul|ol|blockquote|section|article|header|footer)>#i', "\n\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $text);
        $text = (string) preg_replace('/ *\n */', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }
}
