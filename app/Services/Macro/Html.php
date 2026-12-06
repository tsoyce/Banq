<?php

namespace App\Services\Macro;

use DOMDocument;
use DOMXPath;

/** A310 · Разбор HTML-страниц центробанков: строки таблиц как массивы текстов ячеек. */
final class Html
{
    public static function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return new DOMXPath($doc);
    }

    /** @return list<list<string>> строки таблиц, найденных выражением $tables */
    public static function rows(string $html, string $tables = '//table'): array
    {
        $x = self::xpath($html);
        $out = [];
        foreach ($x->query($tables) as $table) {
            foreach ($x->query('.//tr', $table) as $tr) {
                $cells = [];
                foreach ($x->query('./td|./th', $tr) as $td) {
                    $cells[] = self::text($td->textContent);
                }
                $out[] = $cells;
            }
        }

        return $out;
    }

    public static function text(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', $s)));
    }

    /** «14,00» / «15.75%» → 14.0; не число — null. */
    public static function number(string $s): ?float
    {
        return preg_match('/^-?\d+(?:[.,]\d+)?\s*%?$/u', trim($s)) ? (float) str_replace(',', '.', rtrim(trim($s), '% ')) : null;
    }
}
