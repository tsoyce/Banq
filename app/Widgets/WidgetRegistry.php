<?php

namespace App\Widgets;

use App\Models\AdSlot;
use App\Models\NewsSource;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\PostSection;
use App\Models\Widget;
use App\Services\Reviews\ReviewTargets;
use App\Support\Installation;
use App\Support\Navigation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * A60 · Виджеты витрины. Зоны (меню в шапке, боковое меню, главная: верх / колонка / правая колонка; A178 — колонка журнала),
 * виды виджетов с настройками и набор по умолчанию. Админка → Контент → Виджеты (WidgetController).
 *
 * Зона без строк в таблице widgets показывает набор по умолчанию; первое сохранение в админке записывает зону целиком.
 * Строка со страной видна только в ней, без страны — везде.
 */
class WidgetRegistry
{
    private const CACHE = 'widgets.v';

    /** Зоны: ключ => [название, подсказка, группа видов]. */
    public function areas(): array
    {
        return [
            'header' => ['Шапка', 'Пилюли разделов в шапке сайта (на ПК; на узком экране видны первые четыре).', 'menu'],
            'sidebar' => ['Боковое меню', 'Меню слева: полное, только иконки или выезжающее на телефоне. Заголовок начинает группу.', 'menu'],
            'home_top' => ['Главная · верх', 'Во всю ширину над колонками: Hero-слайдер, большие цифры, баннеры.', 'home'],
            'home_main' => ['Главная · основная колонка', 'Широкая колонка главной.', 'home'],
            'home_aside' => ['Главная · правая колонка', 'Узкая колонка справа; на телефоне идёт после основной.', 'home'],
            'home_bottom' => ['Главная · низ', 'Во всю ширину под колонками: журнал, автор, разделы продуктов.', 'home'], // A617
            'blog_aside' => ['Журнал · правая колонка', 'Колонка справа в ленте журнала и его разделах (A178). В разделе «Актуальное» заменяет самое читаемое раздела.', 'home'],
        ];
    }

    /**
     * Виды: ключ => [название, иконка, группа (menu|home), описание, поля настроек].
     * Поле: ['name', 'label', 'type' => text|textarea|number|select|bool|url, 'options', 'default', 'min', 'max', 'help'].
     */
    public function types(): array
    {
        $sections = collect(Navigation::sections())->map(fn ($s) => $s[0])->all();
        $count = fn ($def, $max = 12) => ['name' => 'count', 'label' => 'Сколько показать', 'type' => 'number', 'default' => $def, 'min' => 1, 'max' => $max];

        return [
            // ── меню ──
            'section' => ['Раздел сайта', 'grid', 'menu', 'Пункт меню на раздел: адрес и подсветка — сами.', [
                ['name' => 'key', 'label' => 'Раздел', 'type' => 'select', 'options' => $sections, 'default' => 'news'],
            ]],
            'link' => ['Ссылка', 'link', 'menu', 'Любая ссылка: своя страница, внешний сайт.', [
                ['name' => 'url', 'label' => 'Адрес', 'type' => 'url', 'default' => '/'],
                ['name' => 'icon', 'label' => 'Иконка', 'type' => 'select', 'options' => self::ICONS, 'default' => 'link'],
            ]],
            'heading' => ['Заголовок группы', 'list', 'menu', 'Подпись над группой пунктов бокового меню (в виде «иконки» — черта).', []],

            // ── главная ──
            'hero' => ['Hero-слайдер', 'image', 'home', 'Главные материалы журнала крупно: рисунок или обложка, заголовок, автопрокрутка; рядом — лучшая ставка по вкладам или список «Главное».', [
                $count(5, 8),
                ['name' => 'source', 'label' => 'Что показывать', 'type' => 'select', 'options' => ['mixed' => 'Главные, потом свежие', 'featured' => 'Только главные', 'latest' => 'Только свежие'], 'default' => 'mixed'],
                ['name' => 'interval', 'label' => 'Смена слайда, сек (0 — вручную)', 'type' => 'number', 'default' => 7, 'min' => 0, 'max' => 30],
                // A616 · было «Список рядом» (да/нет)
                ['name' => 'side', 'label' => 'Рядом', 'type' => 'select', 'options' => ['rate' => 'Лучшая ставка по вкладам', 'list' => 'Список «Главное»', 'none' => 'Ничего'], 'default' => 'rate'],
            ]],
            'author' => ['От автора', 'user', 'home', 'Основатель: подпись, свежие статьи и обзоры (без новостей), авторский рейтинг банков.', [ // A262
                ['min' => 0, 'help' => '0 — только имя и ссылки'] + $count(3, 6),
                ['name' => 'rating', 'label' => 'Авторский рейтинг рядом', 'type' => 'bool', 'default' => true],
            ]],
            'pulse' => ['Большие цифры', 'chart', 'home', 'Пульс рынка: лучшая ставка по вкладу, ставка ЦБ и инфляция (или курс валюты), банки и продукты, кэшбэк.', [
                // A313 · вторая плитка: курс уже есть в бегущей строке и карточке «Курсы валют» — по умолчанию ставка и инфляция
                ['name' => 'second', 'label' => 'Вторая плитка', 'type' => 'select', 'options' => self::PULSE_SECOND, 'default' => 'macro',
                    'help' => 'Если у страны нет ставки и инфляции — курс валюты'],
            ]],
            'news' => ['Лента новостей', 'news', 'home', 'Свежие публикации строками со временем — как новостная лента.', [
                $count(8, 20),
                ['name' => 'kind', 'label' => 'Формат', 'type' => 'select', 'options' => ['' => 'Все публикации'] + Post::KINDS, 'default' => ''],
                ['name' => 'section', 'label' => 'Раздел журнала', 'type' => 'select', 'options' => fn () => ['' => 'Все разделы'] + PostSection::cached()->pluck('name', 'slug')->all(), 'default' => ''], // A135
            ]],
            'market_news' => ['Новости рынка', 'trend', 'home', 'Заголовки из источников страны — регулятор, банки, СМИ (админка → Контент → Новости рынка). Ссылка — на первоисточник.', [ // A102
                $count(8, 20),
                ['name' => 'category', 'label' => 'Источники', 'type' => 'select', 'options' => ['' => 'Все'] + NewsSource::CATEGORIES, 'default' => ''],
                ['name' => 'summary', 'label' => 'Анонсы', 'type' => 'bool', 'default' => true],
            ]],
            'trending' => ['Актуальное', 'trend', 'home', 'Самое читаемое за последние дни — крупные номера.', [
                $count(5, 10),
                ['name' => 'days', 'label' => 'За сколько дней', 'type' => 'number', 'default' => 30, 'min' => 1, 'max' => 365],
            ]],
            'journal' => ['Журнал: сетка', 'grid', 'home', 'Карточки публикаций с обложками; можно взять один раздел или рубрику.', [
                $count(6, 12),
                ['name' => 'section', 'label' => 'Раздел журнала', 'type' => 'select', 'options' => fn () => ['' => 'Все разделы'] + PostSection::cached()->pluck('name', 'slug')->all(), 'default' => ''], // A135,
                ['name' => 'category', 'label' => 'Рубрика', 'type' => 'select', 'options' => fn () => ['' => 'Все рубрики'] + PostCategory::query()->ordered()->pluck('name', 'id')->all(), 'default' => ''],
                ['name' => 'tabs', 'label' => 'Переключатель разделов', 'type' => 'bool', 'default' => false], // A617
            ]],
            // A135 · разделы журнала плитками: иконка, число публикаций, свежие заголовки
            'journal_sections' => ['Журнал: разделы', 'layers', 'home', 'Плитки разделов журнала (Новости, Обзоры, Аналитика…) со свежими заголовками.', [
                ['name' => 'headlines', 'label' => 'Заголовков в плитке', 'type' => 'number', 'default' => 2, 'min' => 0, 'max' => 4],
            ]],
            'banner' => ['Большой баннер', 'spark', 'home', 'Свой крупный блок: заголовок, текст, кнопка, фон — градиент, «чернила» или картинка.', [
                ['name' => 'text', 'label' => 'Текст', 'type' => 'textarea', 'default' => ''],
                ['name' => 'kicker', 'label' => 'Метка над заголовком', 'type' => 'text', 'default' => ''],
                ['name' => 'url', 'label' => 'Ссылка', 'type' => 'url', 'default' => ''],
                ['name' => 'button', 'label' => 'Кнопка', 'type' => 'text', 'default' => 'Подробнее'],
                ['name' => 'tone', 'label' => 'Фон', 'type' => 'select', 'options' => ['brand' => 'Фирменный градиент', 'warm' => 'Тёплый градиент', 'ink' => 'Чернила', 'soft' => 'Пастель', 'image' => 'Картинка'], 'default' => 'brand'],
                ['name' => 'image', 'label' => 'Картинка (адрес)', 'type' => 'url', 'default' => '', 'help' => 'для фона «Картинка» или справа на градиенте'],
            ]],
            'deposits' => ['Вклады: лучшие ставки', 'piggy', 'home', 'Топ ставок на выбранный срок и расчёт дохода по любой строке.', [
                $count(6, 12),
                ['name' => 'calc', 'label' => 'Расчёт дохода рядом', 'type' => 'bool', 'default' => true], // A616
            ]],
            'products' => ['Разделы продуктов', 'layers', 'home', 'Большие плитки: карты, вклады, рейтинги, платёжные системы, пакеты услуг, кредиты. Пустые разделы не показываются.', []],
            'ratings' => ['Рейтинг банков', 'star', 'home', 'Народный (или объективный, пока нет отзывов) — топ-3 на фирменном фоне.', []],
            // A90 · свежие отзывы народного рейтинга (любой предмет или один вид)
            'reviews' => ['Свежие отзывы', 'quote', 'home', 'Последние опубликованные отзывы о банках и продуктах страны.', [
                $count(4, 12),
                ['name' => 'about', 'label' => 'О чём', 'type' => 'select', 'options' => fn () => ['' => 'Обо всём'] + collect(ReviewTargets::TYPES)->map(fn ($t) => $t['label'])->all(), 'default' => ''],
            ]],
            'fx' => ['Курсы валют', 'coins', 'home', 'Официальный курс центробанка страны с конвертером.', []],
            'macro' => ['Ставка и инфляция', 'trend', 'home', 'Ключевая ставка центробанка и годовая инфляция страны: изменение, история, следующее решение.', []], // A314
            'actions' => ['Что можно у нас', 'bulb', 'home', 'Список возможностей сайта со ссылками.', []],
            'calc' => ['Калькулятор дохода', 'calc', 'home', 'Сколько принесёт вклад за срок.', []],
            'tags' => ['Темы', 'tag', 'home', 'Популярные теги журнала.', [$count(12, 30)]],
            'ad' => ['Рекламное место', 'box', 'home', 'Место из раздела «Реклама». Пусто, пока нет объявления.', [
                ['name' => 'slot', 'label' => 'Место', 'type' => 'select', 'options' => fn () => $this->adSlots(), 'default' => 'home-wide'],
            ]],
            'html' => ['Свой блок', 'code', 'home', 'Текст или HTML (очищается, как текст статьи).', [
                ['name' => 'html', 'label' => 'Содержимое', 'type' => 'textarea', 'default' => ''],
                ['name' => 'card', 'label' => 'В карточке', 'type' => 'bool', 'default' => true],
            ]],
        ];
    }

    /** Набор по умолчанию: зона => [[вид, заголовок, настройки]]. */
    public function defaults(string $area): array
    {
        $sec = fn ($k) => ['section', null, ['key' => $k]];

        return match ($area) {
            'header' => array_map($sec, Navigation::headerKeys()),
            'sidebar' => collect(Navigation::sideGroups())->flatMap(fn ($g) => [
                ...($g[0] ? [['heading', $g[0], []]] : []),
                ...array_map($sec, $g[1]),
            ])->all(),
            // A617 · главная короче: главное и лучшая ставка → топ ставок с расчётом → новости рынка и курсы → журнал, автор, разделы.
            // «Большие цифры», рейтинг, отзывы, темы и остальные виды ставятся в админке, как раньше.
            'home_top' => [['hero', null, ['count' => 3]], ['deposits', 'Топ ставок', ['count' => 5]], ['ad', null, ['slot' => 'home-wide']]],
            'home_main' => [['market_news', 'Новости рынка', ['count' => 6]]],
            'home_aside' => [['fx', null, []], ['ad', null, ['slot' => 'sidebar']]],
            'home_bottom' => [['journal', 'Журнал', ['count' => 6, 'tabs' => true]], ['author', null, ['count' => 0]], ['products', null, []]],
            // A178 · журнал: самое читаемое, рейтинг, курс, отзывы, реклама — чтобы колонка не пустовала рядом с лентой
            'blog_aside' => [['trending', 'Самое читаемое', ['days' => 365]], ['ratings', null, []], ['fx', null, []], ['reviews', 'Свежие отзывы', ['count' => 3]], ['ad', null, ['slot' => 'sidebar']]],
            default => [],
        };
    }

    /** Виды, доступные в зоне. */
    public function typesFor(string $area): array
    {
        $group = $this->areas()[$area][2] ?? null;
        $types = array_filter($this->types(), fn ($t) => $t[2] === $group);
        if ($area === 'header') {
            unset($types['heading']);
        }

        return $types;
    }

    /** Настройки вида с подставленными умолчаниями. */
    public function settings(string $type, ?array $settings): array
    {
        $out = [];
        foreach ($this->types()[$type][4] ?? [] as $f) {
            $out[$f['name']] = $settings[$f['name']] ?? $f['default'] ?? null;
        }

        return $out;
    }

    /** Опции поля (замыкания вычисляются). */
    public function options(array $field): array
    {
        $o = $field['options'] ?? [];

        return is_callable($o) ? $o() : $o;
    }

    /**
     * Виджеты зоны для витрины: [['id', 'type', 'title', 'settings']] — включённые, для текущей страны.
     * Кеш до следующего сохранения (WidgetRegistry::flush).
     */
    public function for(string $area): array
    {
        $country = country()?->id;
        $version = (int) Cache::get(self::CACHE, 1);

        return Cache::remember("widgets.$version.$area.".($country ?? 0), 3600, function () use ($area, $country) {
            $rows = $this->stored($area);
            if ($rows === null) {
                return $this->defaultRows($area);
            }

            return $rows->filter(fn (Widget $w) => $w->is_active && ($w->country_id === null || $w->country_id === $country))
                ->filter(fn (Widget $w) => isset($this->typesFor($area)[$w->type]))
                ->map(fn (Widget $w) => ['id' => $w->id, 'type' => $w->type, 'title' => $w->title, 'settings' => $this->settings($w->type, $w->settings)])
                ->values()->all();
        });
    }

    /** Строки зоны из базы или null, если зона ещё не настраивалась. */
    public function stored(string $area): ?Collection
    {
        if (! Installation::isInstalled()) {
            return null;
        }
        try {
            $rows = Widget::query()->where('area', $area)->orderBy('sort')->orderBy('id')->get();
        } catch (Throwable) {
            return null; // таблицы ещё нет (до миграции)
        }

        return $rows->isEmpty() ? null : $rows;
    }

    public function defaultRows(string $area): array
    {
        return array_map(fn ($d, $i) => ['id' => null, 'type' => $d[0], 'title' => $d[1], 'settings' => $this->settings($d[0], $d[2])],
            $this->defaults($area), array_keys($this->defaults($area)));
    }

    public function flush(): void
    {
        Cache::forever(self::CACHE, (int) Cache::get(self::CACHE, 1) + 1);
    }

    private function adSlots(): array
    {
        try {
            if (Schema::hasTable('ad_slots')) {
                return AdSlot::query()->orderBy('id')->pluck('name', 'key')->all();
            }
        } catch (Throwable) {
        }

        return ['home-wide' => 'Главная, во всю ширину', 'sidebar' => 'Правая колонка'];
    }

    /** A313 · Что показывать во второй плитке «Больших цифр». */
    public const PULSE_SECOND = ['macro' => 'Ставка и инфляция', 'key_rate' => 'Только ставка ЦБ', 'inflation' => 'Только инфляция', 'fx' => 'Курсы валют', 'none' => 'Ничего'];

    /** Иконки для ссылок меню (подмножество partials/icon). */
    public const ICONS = [
        'link' => 'Ссылка', 'home' => 'Дом', 'news' => 'Газета', 'piggy' => 'Копилка', 'card' => 'Карта', 'gift' => 'Подарок', 'loan' => 'Доллар',
        'bank' => 'Банк', 'globe' => 'Глобус', 'star' => 'Звезда', 'scale' => 'Весы', 'calc' => 'Калькулятор', 'user' => 'Человек', 'users' => 'Люди',
        'heart' => 'Сердце', 'mail' => 'Письмо', 'chart' => 'График', 'trend' => 'Тренд', 'shield' => 'Щит', 'coins' => 'Монеты', 'wallet' => 'Кошелёк',
        'info' => 'Инфо', 'bulb' => 'Лампочка', 'calendar' => 'Календарь', 'award' => 'Награда', 'crown' => 'Корона', 'plane' => 'Самолёт', 'rss' => 'RSS',
    ];
}
