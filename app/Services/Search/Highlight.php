<?php

namespace App\Services\Search;

/** A270 · Подсветка найденных слов: текст экранируется, совпадения — в <mark>. Регистр не важен, е/ё/э — одна буква (как в SiteSearch::fold). */
class Highlight
{
    public static function html(string $text, array $words): string
    {
        $words = array_filter($words, fn ($w) => $w !== '');
        if (! $words) {
            return e($text);
        }
        usort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a)); // длинные первыми: «карта» раньше «кар»
        $alts = array_map(fn ($w) => strtr(preg_quote($w, '/'), ['е' => '[еёэ]', 'ё' => '[еёэ]', 'э' => '[еёэ]']), $words);
        $parts = preg_split('/('.implode('|', $alts).')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return e($text);
        }
        $out = '';
        foreach ($parts as $i => $p) {
            $out .= $i % 2 ? '<mark>'.e($p).'</mark>' : e($p);
        }

        return $out;
    }
}
