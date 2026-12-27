<?php

namespace App\Services\News;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Cleans the text of news articles. The front end prints the content as raw HTML, so nothing unsafe may be stored. */
class NewsHtml
{
    private const PLAIN_ELEMENTS = [
        'p', 'h2', 'h3', 'h4', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'br', 'hr', 'blockquote',
        'table', 'caption', 'thead', 'tbody', 'tr', 'figure', 'figcaption',
    ];

    private static ?HtmlSanitizer $sanitizer = null;

    public static function sanitize(?string $html): ?string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return null;
        }

        // The page title is the only h1
        $html = preg_replace('#<(/?)h1\b#i', '<$1h2', $html);
        $html = self::sanitizer()->sanitize($html);

        // The sanitizer encodes these although they are safe in text and in double-quoted attributes
        return trim(str_replace(['&#039;', '&#39;', '&#43;', '&#61;', '&#64;'], ["'", "'", '+', '=', '@'], $html)) ?: null;
    }

    /** One line of plain text, without tags and entities. */
    public static function plain(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        // A space for each tag, so that "</p><p>" does not join two words
        $text = html_entity_decode(strip_tags(preg_replace('/<(?=[a-z\/])/i', ' <', (string) $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));

        return $text !== '' ? $text : null;
    }

    public static function wordCount(?string $value): int
    {
        return preg_match_all("/[\p{L}\p{N}]+(?:['’.,-][\p{L}\p{N}]+)*/u", (string) self::plain($value));
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer) {
            return self::$sanitizer;
        }

        $config = (new HtmlSanitizerConfig())
            ->allowElement('a', ['href', 'title'])
            ->allowElement('img', ['src', 'alt', 'width', 'height'])
            ->allowElement('th', ['colspan', 'rowspan', 'scope'])
            ->allowElement('td', ['colspan', 'rowspan'])
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['https'])
            ->allowRelativeMedias()
            ->withMaxInputLength(500_000);
        foreach (self::PLAIN_ELEMENTS as $element) {
            $config = $config->allowElement($element);
        }
        // The tag goes, its text stays
        foreach (['div', 'span', 'section', 'article', 'font', 'h5', 'h6'] as $element) {
            $config = $config->blockElement($element);
        }

        return self::$sanitizer = new HtmlSanitizer($config);
    }
}
