<?php

namespace App\Support;

use App\Models\Post;
use App\Models\PostCategory;
use App\Models\PostSection;
use App\Widgets\WidgetRegistry;
use Illuminate\Support\Facades\Route;

/**
 * A57 · Пункты меню витрины: пилюли в шапке и группы бокового меню.
 * Каждый пункт — [key, label, icon, route|url, active-паттерны маршрутов, цвет иконки].
 * Здесь — состав по умолчанию; с A60 порядок и состав задают виджеты (App\Widgets\WidgetRegistry, админка → Виджеты).
 */
class Navigation
{
    /** Все известные разделы сайта. Ключ — стабильный идентификатор пункта (виджет «Раздел» ссылается на него). */
    public static function sections(): array
    {
        return [
            'home' => ['Главная', 'home', 'home', ['home'], null],
            'news' => ['Журнал', 'news', 'blog.index', ['blog.*'], 'var(--brand-1)'],
            'market' => ['Новости рынка', 'trend', 'news.index', ['news.*'], 'var(--brand-2)'], // A102
            'deposits' => ['Вклады', 'piggy', 'deposits.index', ['deposits.index', 'deposits.show'], 'var(--brand-1)'],
            'cards' => ['Карты', 'card', 'cards.index', ['cards.index', 'cards.show'], 'var(--brand-2)'],
            'packages' => ['Пакеты услуг', 'gift', 'packages.index', ['packages.*'], 'var(--brand-3)'],
            'loans' => ['Кредиты', 'loan', 'loans.index', ['loans.*'], 'var(--ok)'], // A84
            'perks' => ['Плюшки', 'plane', 'perks.index', ['perks.*'], 'var(--brand-3)'], // A307 · бизнес-залы, страховки
            'banks' => ['Банки', 'bank', 'banks.index', ['banks.*'], 'var(--brand-2)'],
            'payment-systems' => ['Платёжные системы', 'globe', 'payment-systems.index', ['payment-systems.*'], 'var(--brand-1)'],
            'ratings' => ['Рейтинги', 'star', 'ratings', ['ratings', 'ratings.people', 'ratings.author*'], 'var(--brand-3)'], // A301: + авторские
            'reviews' => ['Отзывы', 'quote', 'reviews.index', ['reviews.index'], 'var(--s-people)'], // A90
            'compare' => ['Сравнение', 'scale', 'compare.index', ['compare.*', 'deposits.compare', 'cards.compare'], 'var(--ok)'],
            'calc' => ['Калькулятор', 'calc', 'home#calc', [], null],
            'author' => ['Автор', 'user', 'author', ['author'], null],
        ] + static::journalSections();
    }

    /** A134 · Разделы журнала пунктами меню: ключ journal:{slug} (виджет «Раздел сайта» может вынести любой отдельно). */
    public static function journalSections(): array
    {
        return PostSection::cached()
            ->mapWithKeys(fn ($s) => ['journal:'.$s->slug => ['Журнал · '.$s->name, $s->icon ?: 'news', '/blog/'.$s->slug, [], $s->color]])->all();
    }

    /** A134 · Подпункты «Журнала» в меню: разделы с in_nav. */
    public static function journalChildren(): array
    {
        $current = static::currentSection();

        return PostSection::cached()->where('in_nav', true)->map(fn ($s) => [
            'key' => 'journal:'.$s->slug, 'label' => $s->name, 'icon' => $s->icon ?: 'news', 'href' => url('/blog/'.$s->slug),
            'active' => $current === $s->slug, 'color' => $s->color,
        ])->values()->all();
    }

    /** A134 · Раздел журнала текущей страницы: /blog/{раздел}, публикация раздела, рубрика раздела. */
    public static function currentSection(): ?string
    {
        static $memo = [];
        $route = request()->route();
        if (! $route || ! request()->routeIs('blog.show', 'blog.category')) {
            return null;
        }
        $key = request()->path();
        if (array_key_exists($key, $memo)) {
            return $memo[$key];
        }
        $sections = PostSection::cached();
        if (request()->routeIs('blog.category')) {
            $cat = $route->parameter('category');
            $id = $cat instanceof PostCategory ? $cat->section_id : null;
        } else {
            $slug = (string) $route->parameter('post');
            if ($sections->firstWhere('slug', $slug)) {
                return $memo[$key] = $slug;
            }
            $id = Post::query()->where('slug', $slug)->value('section_id');
        }

        return $memo[$key] = $id ? $sections->firstWhere('id', $id)?->slug : null;
    }

    /** Пилюли шапки (по умолчанию). */
    public static function headerKeys(): array
    {
        return ['news', 'deposits', 'cards', 'banks', 'ratings', 'compare'];
    }

    /** Группы бокового меню (по умолчанию): [заголовок, [ключи]]. */
    public static function sideGroups(): array
    {
        return [
            [null, ['home', 'news', 'market']],
            ['Продукты', ['deposits', 'cards', 'packages', 'loans', 'perks']], // A307
            ['Банки и системы', ['banks', 'payment-systems', 'ratings', 'reviews']],
            ['Инструменты', ['compare', 'calc']],
        ];
    }

    /** Готовые пилюли шапки (A60: из виджетов зоны «Шапка»). */
    public static function header(): array
    {
        return array_values(array_filter(array_map(fn ($w) => static::fromWidget($w), app(WidgetRegistry::class)->for('header')), fn ($i) => $i && $i['href']));
    }

    /** Готовые группы бокового меню: [['title' => ?string, 'items' => [...]]] (A60: из виджетов зоны «Боковое меню»). */
    public static function side(): array
    {
        $groups = [['title' => null, 'items' => []]];
        foreach (app(WidgetRegistry::class)->for('sidebar') as $w) {
            if ($w['type'] === 'heading') {
                $groups[] = ['title' => $w['title'], 'items' => []];
            } elseif ($item = static::fromWidget($w)) {
                $groups[array_key_last($groups)]['items'][] = $item;
            }
        }

        return array_values(array_filter($groups, fn ($g) => $g['items']));
    }

    /** Пункт меню из виджета «Раздел» или «Ссылка». */
    public static function fromWidget(array $w): ?array
    {
        return match ($w['type']) {
            'section' => static::item((string) ($w['settings']['key'] ?? ''), $w['title']),
            'link' => filled($w['settings']['url'] ?? null) ? static::link($w['title'] ?: 'Ссылка', $w['settings']['url'], $w['settings']['icon'] ?: 'link') : null,
            default => null,
        };
    }

    /** Пункт меню по ключу: label, icon, href (null — «скоро»), active, color. A606: раздел без записей — null. */
    public static function item(string $key, ?string $label = null): ?array
    {
        $s = static::sections()[$key] ?? null;
        if (! $s || ! app(SectionFill::class)->has($key)) {
            return null;
        }
        [$name, $icon, $target, $patterns, $color] = $s;
        $journal = str_starts_with($key, 'journal:') ? substr($key, 8) : null;

        return [
            'key' => $key,
            'label' => $label ?: ($journal ? preg_replace('/^Журнал · /u', '', $name) : $name),
            'icon' => $icon,
            'href' => static::href($target),
            'active' => $journal ? static::currentSection() === $journal : ($patterns && request()->routeIs(...$patterns)),
            'color' => $color,
            'children' => $key === 'news' ? static::journalChildren() : [], // A134 · «Журнал» раскрывается разделами
        ];
    }

    /** Свободная ссылка (виджет «Ссылка»). */
    public static function link(string $label, string $url, string $icon = 'link'): array
    {
        $path = parse_url($url, PHP_URL_PATH);

        return [
            'key' => null, 'label' => $label, 'icon' => $icon, 'href' => $url, 'color' => null,
            'active' => $path && $path !== '/' && str_starts_with('/'.request()->path(), rtrim($path, '/')),
        ];
    }

    private static function href(?string $target): ?string
    {
        if ($target === null) {
            return null;
        }
        if (str_starts_with($target, '/')) {
            return url($target); // A134 · раздел журнала — адрес, а не имя маршрута
        }
        [$name, $hash] = array_pad(explode('#', $target, 2), 2, null);

        return Route::has($name) ? route($name).($hash ? '#'.$hash : '') : null;
    }
}
