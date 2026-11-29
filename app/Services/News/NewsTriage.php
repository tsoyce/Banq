<?php

namespace App\Services\News;

use App\Models\NewsSource;

/**
 * A230 · Разбор новости перед сохранением: по теме ли она (банки, финансы) и спорная ли.
 *
 *   topic  — очки темы: словарь основ (банк, вклад, ставка, курс тенге…) в заголовке ×2 и анонсе ×1, связанные банки
 *            и платёжные системы, тип источника (регулятор и банк — по теме всегда); «чужие» темы (спорт, погода, кино…) — минус.
 *   flags  — почему материал спорный: суд и следствие, мошенничество, банкротство и отзыв лицензии, политика и санкции,
 *            слухи и скандалы, «тема на грани».
 *   verdict — publish (сразу на сайт) | review (на проверку) | drop (не по теме — не сохраняем).
 *
 * Режим источника (publish_mode): auto — доверенный, всё по теме сразу на сайт; smart — бесспорное сразу, спорное на проверку;
 * review — всё на проверку.
 */
class NewsTriage
{
    public const MODES = ['smart' => 'Сам: бесспорное сразу, спорное на проверку', 'auto' => 'Сразу на сайт (доверенный)', 'review' => 'Всё на проверку'];

    public const FLAGS = [
        'legal' => 'суд и следствие',
        'fraud' => 'мошенничество, преступления',
        'collapse' => 'банкротство, отзыв лицензии',
        'politics' => 'политика, санкции',
        'rumor' => 'слухи, скандал',
        'borderline' => 'тема на грани',
        'off_topic' => 'не по теме',
    ];

    /** A233 · Рубрики ленты: первая подходящая по очкам; регулятор — всегда «Регулятор». */
    public const THEMES = [
        'regulator' => 'Регулятор',
        'rates' => 'Ставки и вклады',
        'loans' => 'Кредиты и ипотека',
        'fx' => 'Курсы и валюта',
        'cards' => 'Карты и платежи',
        'invest' => 'Инвестиции и рынок',
        'banks' => 'Банки',
        'economy' => 'Экономика',
    ];

    /** A234 · Значок рубрики (partials.icon). */
    public const THEME_ICONS = ['regulator' => 'shield', 'rates' => 'piggy', 'loans' => 'loan', 'fx' => 'swap', 'cards' => 'card', 'invest' => 'chart', 'banks' => 'bank', 'economy' => 'trend'];

    private const THEME_STEMS = [
        'regulator' => ['нацбанк' => 3, 'центробанк' => 3, 'цб(?!\p{L})' => 3, 'нбрк' => 3, 'аррфр' => 3, 'банк россии' => 3, 'регулятор' => 2, 'базов\p{L}* ставк' => 3, 'ключев\p{L}* ставк' => 3, 'лиценз' => 1],
        'rates' => ['вклад' => 3, 'депозит' => 3, 'сбережен' => 2, 'накоплен' => 1, 'ставк' => 1, 'доходност' => 1],
        'loans' => ['кредит' => 3, 'ипотек' => 3, 'займ' => 2, 'заем' => 2, 'мфо(?!\p{L})' => 3, 'долг' => 1, 'рефинанс' => 3],
        'fx' => ['курс' => 2, 'тенге' => 1, 'рубл' => 1, 'доллар' => 2, 'валют' => 3, 'евро(?!\p{L})' => 1, 'девальвац' => 3, 'юан' => 1],
        'cards' => ['карт(а|ы|у|ой|е|очк|ам|ах)(?!\p{L})' => 3, 'платеж' => 3, 'перевод' => 2, 'кешбэк' => 3, 'кэшбэк' => 3, 'visa(?!\p{L})' => 2, 'mastercard' => 2, 'банкомат' => 2, 'оплат' => 2, 'эквайринг' => 2, 'qr' => 1],
        'invest' => ['бирж' => 3, 'акци(и|й|ям|ями)(?!\p{L})' => 2, 'облигац' => 3, 'пиф(?!\p{L})' => 3, 'офз(?!\p{L})' => 3, 'дивиденд' => 3, 'инвест' => 2, 'kase(?!\p{L})' => 3, 'крипт' => 2, 'биткоин' => 2],
        'banks' => ['\p{L}*банк(?!ет)' => 1, 'bank(?!\p{L})' => 1, 'прибыл' => 1, 'капитал' => 1, 'актив' => 1],
    ];

    /** Основа слова (с начала слова) => вес. Регулярные выражения без разделителей, текст в нижнем регистре, ё → е. */
    private const TOPIC = [
        '\p{L}*банк(?!ет)' => 3, 'bank(?!\p{L})' => 3, 'сбер' => 3, 'втб(?!\p{L})' => 3, 'тинькофф' => 3, 'т-банк' => 3, 'нацбанк' => 4, 'центробанк' => 4, 'цб(?!\p{L})' => 3, 'нбрк' => 4, 'аррфр' => 4, 'финрегулятор' => 4, 'регулятор' => 1,
        'вклад(?!ыш)' => 2, 'депозит' => 3, 'ипотек' => 3, 'кредит' => 3, 'микрокредит' => 3, 'мфо(?!\p{L})' => 3, 'займ' => 2, 'заем' => 2,
        'базов\p{L}* ставк' => 4, 'ключев\p{L}* ставк' => 4, 'процентн\p{L}* ставк' => 3, 'ставк' => 1, 'инфляц' => 2,
        'курс\p{L}* (доллар|тенге|рубл|валют|евро|юан)' => 3, 'тенге' => 1, 'рубл' => 1, 'валют' => 2, 'доллар' => 1,
        'visa(?!\p{L})' => 2, 'mastercard' => 2, 'unionpay' => 2, 'мир(?!\p{L})' => 0, 'платеж' => 2, 'перевод' => 1, 'карт(а|ы|у|ой|е|очк|ам|ах)(?!\p{L})' => 1,
        'банкомат' => 3, 'qr(?!\p{L})' => 1, 'кешбэк' => 2, 'кэшбэк' => 2, 'эквайринг' => 3, 'финтех' => 3, 'необанк' => 3, 'цифров\p{L}* (тенге|рубл)' => 3,
        'финанс' => 2, 'финрын' => 3, 'страхов' => 2, 'пенси' => 1, 'енпф' => 3, 'сбережен' => 2, 'накоплен' => 1,
        'бирж' => 2, 'kase(?!\p{L})' => 3, 'мосбирж' => 3, 'облигац' => 2, 'дивиденд' => 2, 'акци(и|й|ям|ями)(?!\p{L})' => 1, 'инвест' => 2, 'пиф(?!\p{L})' => 3, 'офз(?!\p{L})' => 3, 'минфин' => 2, 'вычет' => 2, 'девальвац' => 3, 'ослаб' => 1, 'укрепил' => 1, 'оплат' => 1, 'биометри' => 1, 'безработиц' => 1, 'ценн\p{L}* бумаг' => 2,
        'прибыл' => 1, 'выручк' => 1, 'капитал' => 1, 'актив' => 1, 'налог' => 1, 'бюджет' => 1, 'эконом' => 1, 'ввп(?!\p{L})' => 2, 'долг' => 1, 'деньг' => 1, 'денежн' => 1,
        'зарплат' => 1, 'крипт' => 2, 'биткоин' => 2, 'лиценз' => 1, 'мошенн' => 1,
    ];

    /** Чужие темы: если о деньгах ни слова — уйдёт в «не по теме». */
    private const OFF = [
        'футбол' => 4, 'хоккей' => 4, 'теннис' => 4, 'олимпи' => 3, 'чемпионат' => 3, 'матч' => 3, 'спортсм' => 3, 'тренер' => 2, 'турнир' => 3, 'боксер' => 3,
        'дтп(?!\p{L})' => 4, 'авари' => 2, 'погод' => 3, 'синоптик' => 4, 'снегопад' => 3, 'гололед' => 3, 'землетряс' => 3, 'пожар' => 3,
        'убийств' => 4, 'убил' => 4, 'изнасил' => 4, 'фильм' => 3, 'кино' => 2, 'сериал' => 3, 'актер' => 3, 'актрис' => 3, 'певиц' => 3, 'певец' => 3,
        'концерт' => 3, 'рецепт' => 3, 'гороскоп' => 4, 'свадьб' => 2, 'знаменитост' => 3, 'шоу(?!\p{L})' => 2, 'избирател' => 3, 'выбор(ы|ов|ах|ам)(?!\p{L})' => 2,
    ];

    private const RED = [
        'legal' => ['суд(?!н|ьб|ов\p{L}*\s+отрасл)', 'иск(?!\p{L})', 'иска(?!\p{L})', 'иском', 'арбитраж', 'прокурат', 'прокурор', 'уголовн', 'задержан', 'арест', 'обыск', 'следств', 'приговор'],
        'fraud' => ['мошенн', 'афер', 'пирамид', 'хищен', 'растрат', 'отмыван', 'взятк', 'коррупц', 'обман'],
        'collapse' => ['банкрот', 'дефолт', 'отзыв\p{L}* лиценз', 'лишил\p{L}* лиценз', 'лишен\p{L}* лиценз', 'ликвидац', 'санац', 'временн\p{L}* администрац', 'принудительн'],
        'politics' => ['санкци', 'иноагент', 'митинг', 'протест', 'войн', 'военн', 'мобилизац', 'выбор(ы|ов|ах|ам)(?!\p{L})', 'депутат', 'партии'],
        'rumor' => ['слух', 'якобы', 'утечк', 'взлом', 'опроверг', 'скандал', 'сенсац', 'шок'],
    ];

    public function __construct(private EntityLinker $linker) {}

    /**
     * @param  array{title: string, summary?: ?string}  $it
     * @return array{topic: int, flags: list<string>, verdict: string, links: array}
     */
    public function assess(NewsSource $source, array $it): array
    {
        $title = self::norm($it['title'] ?? '');
        $summary = self::norm($it['summary'] ?? '');

        $titleLinks = $this->linker->link($it['title'] ?? '', $source->country_id);
        $links = $this->linker->link(($it['title'] ?? '').' '.($it['summary'] ?? ''), $source->country_id);
        if ($source->bank_id && ! in_array($source->bank_id, $links['bank'], true)) {
            $links['bank'][] = $source->bank_id; // пресс-центр банка — новость о нём
        }

        $topic = 2 * self::score($title, self::TOPIC) + self::score($summary, self::TOPIC);
        $off = 2 * self::score($title, self::OFF) + self::score($summary, self::OFF);
        $topic += (count($titleLinks['bank']) + count($titleLinks['payment_system'])) > 0 ? 4 : ((count($links['bank']) + count($links['payment_system'])) > 0 ? 2 : 0);
        if (in_array($source->category, ['regulator', 'bank'], true) || $source->bank_id) {
            $topic += 6;
        }
        $topic -= $off;

        $min = (int) config('banq.news.topic_publish', 6);
        $low = (int) config('banq.news.topic_review', 3);
        $flags = [];
        foreach (self::RED as $flag => $stems) {
            foreach ($stems as $stem) {
                if (preg_match('/(?<!\p{L})'.$stem.'/u', $title.' '.$summary)) {
                    $flags[] = $flag;
                    break;
                }
            }
        }
        if ($topic < $low) {
            return ['topic' => $topic, 'flags' => ['off_topic'], 'verdict' => 'drop', 'links' => $links, 'theme' => null];
        }
        if ($topic < $min) {
            $flags[] = 'borderline';
        }

        $mode = $source->publish_mode ?: 'smart';
        $verdict = match ($mode) {
            'auto' => 'publish',
            'review' => 'review',
            default => $flags ? 'review' : 'publish',
        };

        return ['topic' => $topic, 'flags' => array_values(array_unique($flags)), 'verdict' => $verdict, 'links' => $links,
            'theme' => self::themeOf($source->category, $it['title'] ?? '', $it['summary'] ?? null)];
    }

    /**
     * Пересмотреть ждущие проверки (и опубликованные автоматически без решения человека) по нынешним правилам:
     * не по теме — «отклонено», бесспорное — на сайт, спорное — остаётся ждать. Решения модератора не трогаем.
     *
     * @return array{published: int, rejected: int, review: int}
     */
    public function retriage(): array
    {
        $out = ['published' => 0, 'rejected' => 0, 'review' => 0];
        \App\Models\NewsItem::query()->with('source')->whereNull('moderated_by')->whereIn('status', ['pending', 'published'])
            ->chunkById(200, function ($items) use (&$out) {
                foreach ($items as $item) {
                    if (! $item->source) {
                        continue;
                    }
                    $a = $this->assess($item->source, ['title' => $item->title, 'summary' => $item->summary]);
                    $status = ['publish' => 'published', 'review' => 'pending', 'drop' => 'rejected'][$a['verdict']];
                    $item->forceFill(['topic_score' => max(-999, min(999, $a['topic'])), 'flags' => $a['flags'] ?: null, 'status' => $status,
                        'theme' => $a['theme'] ?? $item->theme])->save();
                    $out[['published' => 'published', 'pending' => 'review', 'rejected' => 'rejected'][$status]]++;
                }
            });

        return $out;
    }

    /** A233 · Рубрика новости (ключ THEMES). */
    public static function themeOf(?string $category, string $title, ?string $summary = null): string
    {
        if ($category === 'regulator') {
            return 'regulator';
        }
        $t = self::norm($title);
        $sm = self::norm((string) $summary);
        $best = ['economy', 0];
        foreach (self::THEME_STEMS as $theme => $dict) {
            $score = 2 * self::score($t, $dict) + self::score($sm, $dict);
            if ($score > $best[1]) {
                $best = [$theme, $score];
            }
        }

        return $best[0];
    }

    public static function flagLabels(?array $flags): array
    {
        return array_values(array_filter(array_map(fn ($f) => self::FLAGS[$f] ?? null, (array) $flags)));
    }

    private static function norm(string $s): string
    {
        return str_replace('ё', 'е', mb_strtolower(strip_tags($s)));
    }

    private static function score(string $text, array $dict): int
    {
        if ($text === '') {
            return 0;
        }
        $sum = 0;
        foreach ($dict as $stem => $w) {
            if ($w && preg_match('/(?<!\p{L})'.$stem.'/u', $text)) {
                $sum += $w;
            }
        }

        return $sum;
    }
}
