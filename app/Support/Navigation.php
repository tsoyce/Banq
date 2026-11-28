<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * A57 · Пункты меню витрины: пилюли в шапке и группы бокового меню.
 * Каждый пункт — [key, label, icon, route|url, active-паттерны маршрутов, цвет иконки].
 * Порядок и состав по умолчанию; с A61 (виджеты) их переопределяет админка — см. App\Widgets.
 */
class Navigation
{
    /** Все известные разделы сайта. Ключ — стабильный идентификатор пункта (виджет «Раздел» ссылается на него). */
    public static function sections(): array
    {
        return [
            'home' => ['Главная', 'home', 'home', ['home'], null],
            'news' => ['Журнал', 'news', 'blog.index', ['blog.*'], 'var(--brand-1)'],
            'deposits' => ['Вклады', 'piggy', 'deposits.index', ['deposits.index', 'deposits.show'], 'var(--brand-1)'],
            'cards' => ['Карты', 'card', 'cards.index', ['cards.index', 'cards.show'], 'var(--brand-2)'],
            'packages' => ['Пакеты услуг', 'gift', 'packages.index', ['packages.*'], 'var(--brand-3)'],
            'loans' => ['Кредиты', 'loan', null, [], 'var(--ok)'],
            'banks' => ['Банки', 'bank', 'banks.index', ['banks.*'], 'var(--brand-2)'],
            'payment-systems' => ['Платёжные системы', 'globe', 'payment-systems.index', ['payment-systems.*'], 'var(--brand-1)'],
            'ratings' => ['Рейтинги', 'star', 'ratings', ['ratings'], 'var(--brand-3)'],
            'compare' => ['Сравнение', 'scale', 'compare.index', ['compare.*', 'deposits.compare', 'cards.compare'], 'var(--ok)'],
            'calc' => ['Калькулятор', 'calc', 'home#calc', [], null],
            'author' => ['Автор', 'user', 'author', ['author'], null],
        ];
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
            [null, ['home', 'news']],
            ['Продукты', ['deposits', 'cards', 'packages', 'loans']],
            ['Банки и системы', ['banks', 'payment-systems', 'ratings']],
            ['Инструменты', ['compare', 'calc']],
        ];
    }

    /** Готовые пилюли шапки. */
    public static function header(): array
    {
        return array_values(array_filter(array_map(fn ($k) => static::item($k), static::headerKeys()), fn ($i) => $i && $i['href']));
    }

    /** Готовые группы бокового меню: [['title' => ?string, 'items' => [...]]]. */
    public static function side(): array
    {
        return array_map(fn ($g) => [
            'title' => $g[0],
            'items' => array_values(array_filter(array_map(fn ($k) => static::item($k), $g[1]))),
        ], static::sideGroups());
    }

    /** Пункт меню по ключу: label, icon, href (null — «скоро»), active, color. */
    public static function item(string $key, ?string $label = null): ?array
    {
        $s = static::sections()[$key] ?? null;
        if (! $s) {
            return null;
        }
        [$name, $icon, $target, $patterns, $color] = $s;

        return [
            'key' => $key,
            'label' => $label ?: $name,
            'icon' => $icon,
            'href' => static::href($target),
            'active' => $patterns && request()->routeIs(...$patterns),
            'color' => $color,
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
        [$name, $hash] = array_pad(explode('#', $target, 2), 2, null);

        return Route::has($name) ? route($name).($hash ? '#'.$hash : '') : null;
    }
}
