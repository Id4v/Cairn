<?php

namespace App\Text;

/**
 * Helpers around the HTML written with the rich text editor (sanitized by the `app.rich_text`
 * sanitizer, see config/packages/html_sanitizer.yaml).
 */
final class RichText
{
    /** Tags the editor produces: their presence tells the HTML of the editor from plain text */
    public const string EDITOR_TAGS = 'p|br|strong|em|u|s|ul|ol|li|blockquote|code|a';

    /**
     * Whether the value has none of the editor's tags: typed in the plain <textarea> shown without
     * JavaScript. "Appel avec <Jeanne>" stays text.
     */
    public static function isPlainText(string $value): bool
    {
        return preg_match('#</?(?:'.self::EDITOR_TAGS.')(?:\s[^>]*)?/?>#i', $value) !== 1;
    }

    /**
     * Escapes plain text into paragraphs: a blank line starts a paragraph, a line break stays one.
     */
    public static function fromPlainText(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') {
            return '';
        }

        $paragraphs = preg_split('/\n{2,}/', $text) ?: [];

        return implode('', array_map(
            static fn (string $paragraph): string => '<p>'.nl2br(htmlspecialchars(trim($paragraph), \ENT_QUOTES | \ENT_HTML5), false).'</p>',
            $paragraphs,
        ));
    }

    /**
     * The text of the HTML, one line per block, without formatting (excerpts, emptiness check).
     */
    public static function toPlainText(string $html): string
    {
        $html = preg_replace('#<br\s*/?>|</(p|li|blockquote)>#i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5);

        return trim(preg_replace("/[ \t]*\n[\s]*/", "\n", $text) ?? $text);
    }
}
