<?php

namespace App\Services\Reviews;

use App\Models\Review;

/**
 * A90 · Автоматические метки для модератора — подсказки, не решения: отзыв всё равно проверяет человек.
 * Ставятся при каждой отправке/правке (ReviewController), «жалобы» — при жалобе читателя.
 */
class ReviewFlags
{
    public const LABELS = [
        'contacts' => 'ссылки или контакты',
        'card_number' => 'похоже на номер карты',
        'profanity' => 'грубые слова',
        'caps' => 'много КАПСА',
        'new_account' => 'новый аккаунт',
        'same_ip' => 'несколько авторов с одного IP',
        'duplicate' => 'повтор текста',
        'burst' => 'много отзывов за сутки',
        'reported' => 'есть жалобы',
    ];

    /** Корни грубых слов — короткий список для подсказки модератору (не фильтр). */
    private const ROUGH = ['хуй', 'хуе', 'хуё', 'пизд', 'ебан', 'ебат', 'ёбан', 'бля', 'сука', 'мудак', 'гандон', 'долбо', 'уёб', 'уеб', 'дерьм', 'говн'];

    /** @return list<string> */
    public static function detect(Review $r): array
    {
        $text = trim($r->title.' '.$r->body.' '.$r->pros.' '.$r->cons);
        $lower = mb_strtolower($text);
        $flags = [];

        if (preg_match('~(https?://|www\.|\b[a-z0-9-]+\.(kz|ru|com|net|org|io|me|uz|kg|by)\b|@[a-z0-9_]{3,}|\+\d{1,3}[\s(-]*\d{3}[\s)-]*\d{3}[\s-]?\d{2}[\s-]?\d{2}|\b8[\s(-]*\d{3}[\s)-]*\d{3}[\s-]?\d{2}[\s-]?\d{2}\b|[\w.+-]+@[\w-]+\.\w+)~iu', $text)) {
            $flags[] = 'contacts';
        }
        if (preg_match('~\b\d{4}[\s-]?\d{4}[\s-]?\d{4}[\s-]?\d{4}\b~', $text)) {
            $flags[] = 'card_number';
        }
        foreach (self::ROUGH as $root) {
            if (str_contains($lower, $root)) {
                $flags[] = 'profanity';
                break;
            }
        }
        $letters = preg_replace('~[^\p{L}]~u', '', $text);
        $upper = preg_replace('~[^\p{Lu}]~u', '', $text);
        if (mb_strlen($letters) >= 40 && mb_strlen($upper) / mb_strlen($letters) > 0.5) {
            $flags[] = 'caps';
        }
        if ($r->user && $r->user->created_at && $r->user->created_at->gt(now()->subDay())) {
            $flags[] = 'new_account';
        }

        $others = Review::query()->where('user_id', '!=', $r->user_id)->when($r->exists, fn ($q) => $q->whereKeyNot($r->id));
        if ($r->ip && (clone $others)->where('ip', $r->ip)->where('created_at', '>', now()->subDays(7))->distinct()->count('user_id') >= 1) {
            $flags[] = 'same_ip';
        }
        if (mb_strlen($r->body) >= 40 && (clone $others)->where('body', $r->body)->exists()) {
            $flags[] = 'duplicate';
        }
        if (Review::query()->where('user_id', $r->user_id)->when($r->exists, fn ($q) => $q->whereKeyNot($r->id))->where('updated_at', '>', now()->subDay())->count() >= 4) {
            $flags[] = 'burst';
        }
        if ($r->reports > 0) {
            $flags[] = 'reported';
        }

        return $flags;
    }
}
