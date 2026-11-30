<?php

declare(strict_types=1);

namespace Masilia\IbexaNewsletter\Settings;

/**
 * The colours, the font and the logo of a site, as the mails and the pages of the newsletter wear them. A mail client ignores CSS
 * variables, so the templates write these values in their inline styles. Every value is checked: one that is not a hex colour, a
 * plain font list, a small radius or an https address falls back to its default, so nothing a project writes can inject CSS or HTML.
 *
 * @internal
 */
final readonly class MailTokens
{
    public const string PRIMARY = '#1f4e79';
    public const string PRIMARY_CONTRAST = '#ffffff';
    public const string TEXT = '#1f2937';
    public const string MUTED = '#6b7280';
    public const string BACKGROUND = '#f3f4f6';
    public const string SURFACE = '#ffffff';
    public const string FONT_FAMILY = '-apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif';
    public const string RADIUS = '8px';

    /** What the settings call each token, in the order the templates meet them. */
    public const array NAMES = ['primary', 'primary_contrast', 'text', 'muted', 'background', 'surface', 'link', 'font_family', 'radius', 'logo_url'];

    /**
     * @param string      $primary         The brand colour: the header, the buttons
     * @param string      $primaryContrast The colour of what is written on the brand colour
     * @param string      $text            The body text
     * @param string      $muted           The small print
     * @param string      $background      Behind the mail
     * @param string      $surface         The card that holds the mail
     * @param string      $link            The links (the brand colour when the site says none)
     * @param string      $fontFamily      A list of font names, with a generic family at the end
     * @param string      $radius          The rounding of the card and of the buttons, in px
     * @param string|null $logoUrl         An https address of the logo, shown in the header (none: the name of the site)
     */
    public function __construct(
        public string $primary = self::PRIMARY,
        public string $primaryContrast = self::PRIMARY_CONTRAST,
        public string $text = self::TEXT,
        public string $muted = self::MUTED,
        public string $background = self::BACKGROUND,
        public string $surface = self::SURFACE,
        public string $link = self::PRIMARY,
        public string $fontFamily = self::FONT_FAMILY,
        public string $radius = self::RADIUS,
        public ?string $logoUrl = null,
    ) {
    }

    /**
     * @param array<string, mixed> $values The tokens a site says, by their setting names (`primary`, `font_family`…); what it does not say stays at the default
     */
    public static function fromValues(array $values): self
    {
        $primary = self::color($values['primary'] ?? null, self::PRIMARY);

        return new self(
            primary: $primary,
            primaryContrast: self::color($values['primary_contrast'] ?? null, self::PRIMARY_CONTRAST),
            text: self::color($values['text'] ?? null, self::TEXT),
            muted: self::color($values['muted'] ?? null, self::MUTED),
            background: self::color($values['background'] ?? null, self::BACKGROUND),
            surface: self::color($values['surface'] ?? null, self::SURFACE),
            link: self::color($values['link'] ?? null, $primary),
            fontFamily: self::fonts($values['font_family'] ?? null),
            radius: self::radius($values['radius'] ?? null),
            logoUrl: self::https($values['logo_url'] ?? null),
        );
    }

    private static function color(mixed $value, string $default): string
    {
        return is_string($value) && preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', trim($value)) === 1 ? strtolower(trim($value)) : $default;
    }

    /** Font names and commas only: no quote, no semicolon, no parenthesis. */
    private static function fonts(mixed $value): string
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9][A-Za-z0-9 ,-]{0,150}$/', trim($value)) === 1 ? trim($value) : self::FONT_FAMILY;
    }

    private static function radius(mixed $value): string
    {
        $text = is_int($value) || is_string($value) ? trim((string) $value) : '';

        return preg_match('/^(\d{1,2})(?:px)?$/', $text, $m) === 1 && (int) $m[1] <= 32 ? $m[1].'px' : self::RADIUS;
    }

    private static function https(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('#^https://[^\s"\'<>()\\\\]{1,500}$#', trim($value)) !== 1) {
            return null;
        }

        return trim($value);
    }
}
