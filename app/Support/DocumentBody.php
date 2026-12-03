<?php

namespace App\Support;

/**
 * Renders a document body: markdown parts separated by lines holding only
 * `\newpage`, joined by page-break markers the sheet paginator acts on.
 */
final class DocumentBody
{
    public const BREAK = '<div class="pagebreak" data-pagebreak></div>';

    public static function toHtml(?string $markdown): string
    {
        $parts = preg_split('/^[ \t]*\\\\newpage[ \t]*$/m', str_replace("\r\n", "\n", (string) $markdown));

        // Empty parts (break at the start/end, or two in a row) would make blank pages.
        $rendered = array_filter(
            array_map(fn ($part) => Markdown::toHtml($part), $parts),
            fn ($html) => trim($html) !== '',
        );

        return implode(self::BREAK, $rendered);
    }
}
