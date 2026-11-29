<?php

namespace App\Services\Harvest;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use Symfony\Component\CssSelector\CssSelectorConverter;
use Throwable;

/**
 * A103 · HTML-таблица со страницы банка → строки сущности обмена.
 * config: selector (CSS таблицы, по умолчанию первая), header_row (номер строки заголовка, с 0; по умолчанию — первая с th или первая),
 *         columns {«заголовок или номер колонки» → поле сущности}, constants {поле → значение} (bank, product, currency…),
 *         skip_empty (поле: строка без него пропускается), percent (поля: «14,5 %» → 14.5).
 * Колонки без сопоставления пропускаются; если columns пусто — заголовки идут как есть (движок обмена понимает русские подписи полей).
 */
class TableExtractor
{
    public function rows(string $html, array $config): array
    {
        $doc = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new DOMXPath($doc);
        try {
            $table = $xp->query((new CssSelectorConverter)->toXPath(trim((string) ($config['selector'] ?? '')) ?: 'table'))->item(0);
        } catch (Throwable $e) {
            throw new RuntimeException('селектор таблицы не разобран: '.$e->getMessage());
        }
        if (! $table instanceof DOMElement) {
            throw new RuntimeException('таблица по селектору не найдена — сайт мог поменять вёрстку');
        }

        $grid = [];
        foreach ($xp->query('.//tr', $table) as $tr) {
            $cells = [];
            foreach ($xp->query('./th|./td', $tr) as $td) {
                $text = trim(preg_replace('/\s+/u', ' ', $td->textContent));
                $span = max(1, (int) $td->getAttribute('colspan'));
                for ($i = 0; $i < $span; $i++) {
                    $cells[] = $text;
                }
            }
            if (array_filter($cells, fn ($c) => $c !== '')) {
                $grid[] = ['cells' => $cells, 'th' => $xp->query('./th', $tr)->length > 0];
            }
        }
        if (! $grid) {
            return [];
        }
        $h = isset($config['header_row']) ? (int) $config['header_row'] : (collect($grid)->search(fn ($r) => $r['th']) ?: 0);
        $headers = $grid[$h]['cells'] ?? [];
        $map = (array) ($config['columns'] ?? []);
        $percent = (array) ($config['percent'] ?? []);
        $constants = (array) ($config['constants'] ?? []);
        $skip = $config['skip_empty'] ?? null;

        $rows = [];
        foreach (array_slice($grid, $h + 1) as $r) {
            $row = [];
            foreach ($r['cells'] as $i => $value) {
                $header = $headers[$i] ?? (string) $i;
                $field = $map ? ($map[$header] ?? $map[(string) $i] ?? null) : $header;
                if ($field === null || $field === '') {
                    continue;
                }
                $row[$field] = in_array($field, $percent, true) ? self::number($value) : $value;
            }
            $row = $constants + array_filter($row, fn ($v) => $v !== '' && $v !== null);
            if ($skip && ($row[$skip] ?? null) === null) {
                continue;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** «14,5 %», «до 16.2%», «—» → 14.5 | 16.2 | null. */
    public static function number(string $v): ?float
    {
        return preg_match('/-?\d+(?:[.,]\d+)?/', str_replace(["\u{00A0}", ' '], '', $v), $m) ? (float) str_replace(',', '.', $m[0]) : null;
    }
}
