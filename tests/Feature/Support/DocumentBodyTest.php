<?php

use App\Support\DocumentBody;

test('renders markdown with tables', function () {
    $html = DocumentBody::toHtml("# Titel\n\n| A | B |\n|---|--:|\n| x | 1 |");

    expect($html)->toContain('<h1>Titel</h1>')->toContain('<table>')->toContain('<td align="right">1</td>');
});

test('a line with only \newpage becomes a page-break marker', function () {
    $html = DocumentBody::toHtml("Eins\n\n\\newpage\n\nZwei");

    expect(substr_count($html, 'data-pagebreak'))->toBe(1);
    expect(strpos($html, 'Eins'))->toBeLessThan(strpos($html, 'data-pagebreak'));
    expect(strpos($html, 'data-pagebreak'))->toBeLessThan(strpos($html, 'Zwei'));
    expect($html)->not->toContain('newpage');
});

test('\newpage tolerates surrounding whitespace and CRLF', function () {
    expect(DocumentBody::toHtml("Eins\r\n  \\newpage  \r\nZwei"))->toContain('data-pagebreak');
});

test('\newpage inside a sentence is left alone', function () {
    expect(DocumentBody::toHtml('Use \newpage for breaks'))->not->toContain('data-pagebreak');
});

test('leading, trailing and doubled breaks produce no empty pages', function () {
    expect(substr_count(DocumentBody::toHtml("\\newpage\nEins\n\\newpage\n\\newpage\nZwei\n\\newpage"), 'data-pagebreak'))->toBe(1);
});

test('raw html is escaped', function () {
    expect(DocumentBody::toHtml('<script>x</script>'))->not->toContain('<script>');
});

test('empty input renders nothing', function () {
    expect(DocumentBody::toHtml(''))->toBe('');
    expect(DocumentBody::toHtml(null))->toBe('');
});
