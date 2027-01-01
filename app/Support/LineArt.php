<?php

namespace App\Support;

use App\Models\Post;

/**
 * A614 · Какой предмет рисовать линиями (resources/js/lines.js): силуэт подбирается по словам заголовка,
 * иначе — по разделу журнала. Имена силуэтов — ключи resources/js/line-masks.js.
 */
final class LineArt
{
    /** Порядок важен: сначала точные темы, потом общие («вклад» встречается и в текстах о гарантии). */
    private const WORDS = [
        'split' => 'одном банке|гаранти|диверсифи|кфгд|фондгарант',
        'plane' => 'travel|путешеств|мил[ьия]|авиа|lounge|бизнес.?зал|priority|аэропорт',
        'house' => 'ипотек|жиль|недвижим|отбасы|квартир',
        'lock' => 'безопасн|мошенн|блокиров|3.?d.?secure|парол|взлом',
        'phone' => 'приложени|мобильн|apple pay|google pay|samsung pay|онлайн.?банк|\bдбо\b|\bqr\b|ios|android',
        'gift' => 'кэшб|кешб|бонус|подар|плюшк|акци',
        'card' => '\bкарт|card|infinite|platinum|signature',
        'globe' => 'visa|mastercard|unionpay|платёжн|платежн|swift|перевод|форекс|forex|валют|курс',
        'pack' => 'пакет|премиум|premium|привилеги|private',
        'flat' => 'базов|ключев|нацбанк|регулятор|инфляц|центробанк',
        'bars' => 'ставк|рейтинг|итог|сравнен|топ.?\d',
        'five' => 'пять|\b5\b',
        'coins' => 'вклад|депозит|накоп|сбереж|деньг|доход',
        'wallet' => 'кошел|наличн|банкомат|зарплат',
        'key' => 'кредит|заём|займ|рассроч',
        'man' => 'клиентск|опыт|сервис|поддержк|отделени',
        'bank' => 'банк|bank',
    ];

    private const SECTIONS = ['news' => 'page', 'reviews' => 'star', 'analytics' => 'bars', 'guides' => 'ok', 'opinion' => 'quote', 'tech' => 'phone', 'life' => 'man'];

    public static function forText(string $text): ?string
    {
        foreach (self::WORDS as $mask => $words) {
            if (preg_match('/'.$words.'/iu', $text)) {
                return $mask;
            }
        }

        return null;
    }

    public static function forPost(Post $post): string
    {
        return self::forText((string) $post->title) ?? self::SECTIONS[$post->section?->slug ?? ''] ?? 'ta';
    }
}
