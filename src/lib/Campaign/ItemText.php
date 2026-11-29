<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Campaign;

use DOMDocument;
use Stringable;

/**
 * The words of a content for a mail, from what its fields hold: plain text, short, without markup.
 *
 * @internal
 */
final class ItemText
{
    /** @return list<string> The names in a list that is written "a, b ,c" */
    public static function names(string $commaSeparated): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $commaSeparated)), static fn (string $name): bool => $name !== ''));
    }

    /** The text of a field value: a string, or the markup of a rich text, or a value that can be written; empty for anything else. */
    public static function fromValue(mixed $value): string
    {
        if ($value instanceof DOMDocument) {
            return self::collapse($value->textContent);
        }
        // The value of a rich text field holds its document as `xml`.
        $xml = is_object($value) ? (get_object_vars($value)['xml'] ?? null) : null;
        if ($xml instanceof DOMDocument) {
            return self::collapse($xml->textContent);
        }
        if (is_string($value) || $value instanceof Stringable) {
            // A text may carry markup (a text block, an old rich text): the tags are not words.
            return self::collapse(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return '';
    }

    /** A text cut at a word, with an ellipsis, when it is longer than the limit. */
    public static function shorten(string $text, int $limit = 280): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        $cut = mb_substr($text, 0, $limit);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $limit / 2 ? mb_substr($cut, 0, $space) : $cut, " \t\n\r.,;:").'…';
    }

    /**
     * The text of the first of the fields that has words.
     *
     * @param array<string, mixed> $fields The values by field identifier
     * @param list<string>         $names  The identifiers to look at, in order
     */
    public static function firstFilled(array $fields, array $names): ?string
    {
        foreach ($names as $name) {
            $text = self::fromValue($fields[$name] ?? null);
            if ($text !== '') {
                return $text;
            }
        }

        return null;
    }

    private static function collapse(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
