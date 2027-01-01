<?php

namespace App\Admin;

use App\Models\Comment;
use App\Models\Harvest;
use App\Models\NewsItem;
use App\Models\Review;
use App\Models\User;
use App\Support\StaffAccess;
use Illuminate\Support\Facades\Route;

/**
 * A70 · Карта админки — один источник для меню, хлебных крошек, поиска ⌘K и обзора.
 *
 * Группы: Контент / Каталог / Данные / Реклама / Сайт / Люди. Пункт — ресурс из ResourceRegistry (подпись, иконка и роли
 * берутся у ресурса) или своя страница (route + роли). Пункт с маршрутом, которого ещё нет (например, «Виджеты» —
 * их добавит переработка витрины), показывается как «скоро» и не ломает меню.
 */
class Navigation
{
    /** @var array<string, array> группы по роли — бейджи считаются один раз за запрос */
    private array $memo = [];

    public function __construct(private ResourceRegistry $registry) {}

    /**
     * @return list<array{key: string, label: string, icon: string, items: list<array>}>
     */
    public function groups(?User $user = null): array
    {
        $role = ($user ?? auth()->user())?->role;
        if (isset($this->memo[(string) $role])) {
            return $this->memo[(string) $role];
        }
        $groups = [];
        foreach ($this->map() as $g) {
            $items = [];
            foreach ($g['items'] as $it) {
                $it = $this->resolve($it);
                if ($it && StaffAccess::sees($role, $it['roles'], $it['key'])) {
                    $items[] = $it;
                }
            }
            if ($items) {
                $groups[] = [...$g, 'items' => $items];
            }
        }

        return $this->memo[(string) $role] = $groups;
    }

    /** Все доступные пункты одним списком (поиск ⌘K). */
    public function items(?User $user = null): array
    {
        return collect($this->groups($user))->flatMap(fn ($g) => array_map(fn ($it) => [...$it, 'group' => $g['label']], $g['items']))->all();
    }

    /** Текущие [группа, пункт] для хлебных крошек — по активному пункту. */
    public function current(?User $user = null): ?array
    {
        foreach ($this->groups($user) as $g) {
            foreach ($g['items'] as $it) {
                if ($it['active']) {
                    return [$g, $it];
                }
            }
        }

        return null;
    }

    /** Подпись группы, где живёт ресурс (вместо прежней «Данные»/«Сообщество» над заголовком). */
    public function groupOf(string $resourceKey): ?string
    {
        foreach ($this->map() as $g) {
            foreach ($g['items'] as $it) {
                if (($it['resource'] ?? null) === $resourceKey) {
                    return $g['label'];
                }
            }
        }

        return null;
    }

    /** Быстрые действия: создать запись — для палитры, обзора и меню «Добавить» (A578). */
    public function quickActions(?User $user = null): array
    {
        $role = ($user ?? auth()->user())?->role;
        if (! in_array($role, ['admin', 'editor'], true)) { // A621 · модератор и тестер ничего не создают
            return [];
        }
        $out = [];
        // A578 · short — подпись в меню «Добавить» (как «Запись / Страницу» у WordPress), group — разделы меню
        foreach ([
            'posts' => ['Новая публикация', 'Публикацию', 'write'], 'pages' => ['Новая страница', 'Страницу', 'write'],
            'deposits' => ['Новый вклад', 'Вклад', 'catalog'], 'cards' => ['Новая карта', 'Карту', 'catalog'], 'loans' => ['Новый кредит', 'Кредит', 'catalog'],
            'packages' => ['Новый пакет услуг', 'Пакет услуг', 'catalog'], 'banks' => ['Новый банк', 'Банк', 'catalog'], 'perks' => ['Новая плюшка', 'Плюшку', 'catalog'],
            'ad-campaigns' => ['Новая рекламная кампания', 'Рекламную кампанию', 'site'], 'redirects' => ['Новый редирект', 'Редирект', 'site'],
        ] as $key => [$label, $short, $group]) {
            $r = $this->registry->all()[$key] ?? null;
            if ($r && $r->canCreate() && in_array($role, $r->roles(), true)) {
                $out[] = ['label' => $label, 'short' => $short, 'group' => $group, 'icon' => $r->icon(), 'url' => route('admin.resource.create', $key), 'resource' => $key];
            }
        }
        $out[] = ['label' => 'Залить данные', 'short' => 'Данные из файла', 'group' => 'site', 'icon' => 'upload', 'url' => route('admin.exchange.index'), 'resource' => null];

        return $out;
    }

    // ── Карта ───────────────────────────────────────────────

    private function map(): array
    {
        $both = ['admin', 'editor'];
        $admin = ['admin'];

        return [
            ['key' => 'content', 'label' => 'Контент', 'icon' => 'news', 'items' => [
                ['resource' => 'posts', 'keywords' => 'блог журнал статьи новости записи'],
                ['resource' => 'pages', 'keywords' => 'о проекте контакты'],
                ['resource' => 'post-sections', 'keywords' => 'разделы журнала новости обзоры аналитика гайды мнения'], // A136
                ['resource' => 'post-categories', 'keywords' => 'категории рубрики блога'],
                ['resource' => 'comments', 'badge' => fn () => Comment::where('status', 'pending')->count(), 'keywords' => 'модерация'],
                ['route' => 'admin.reviews.index', 'match' => 'admin.reviews.*', 'label' => 'Отзывы', 'icon' => 'quote', 'roles' => $both,
                    'badge' => fn () => Review::pending()->count(), 'keywords' => 'модерация народный рейтинг'],
                ['resource' => 'news', 'badge' => fn () => NewsItem::pending()->count(), 'keywords' => 'новости рынка rss агрегатор модерация'], // A101
                ['resource' => 'news-sources', 'keywords' => 'rss atom лента сми пресс-релизы нацбанк'],
                ['route' => 'admin.widgets.index', 'match' => 'admin.widgets.*', 'label' => 'Виджеты', 'icon' => 'grid', 'roles' => $both,
                    'keywords' => 'меню главная сайдбар блоки порядок'],
            ]],
            ['key' => 'catalog', 'label' => 'Каталог', 'icon' => 'bank', 'items' => [
                ['route' => 'admin.tariffs.index', 'match' => 'admin.tariffs.*', 'label' => 'Тарифы', 'icon' => 'table', 'roles' => $both, // A330
                    'keywords' => 'тарифы таблица excel комиссии обслуживание кэшбэк ставки сетка'],
                ['resource' => 'countries'],
                ['resource' => 'banks', 'keywords' => 'бвд'],
                ['resource' => 'deposits', 'keywords' => 'депозиты'],
                ['resource' => 'rates', 'keywords' => 'проценты гэсв'],
                ['resource' => 'cards', 'keywords' => 'дебетовые кредитные'],
                ['resource' => 'packages', 'keywords' => 'тарифы'],
                ['resource' => 'loans', 'keywords' => 'займы ипотека автокредит рефинансирование овердрафт'], // A83
                ['resource' => 'payment-systems', 'keywords' => 'мпс visa mastercard мир'],
                ['resource' => 'card-tiers', 'keywords' => 'classic gold platinum значки'],
                ['resource' => 'perks', 'keywords' => 'бизнес-залы lounge priority pass loungekey dragonpass страховка fast track консьерж'], // A308
                ['route' => 'admin.ratings.index', 'match' => 'admin.ratings.*', 'label' => 'Рейтинги', 'icon' => 'star', 'roles' => $both, 'keywords' => 'оценки места'],
                ['route' => 'admin.author-ratings.index', 'match' => 'admin.author-ratings.*', 'label' => 'Авторские рейтинги', 'icon' => 'crown', 'roles' => $both, 'keywords' => 'мой рейтинг цифровизация критерии баллы'], // A303
            ]],
            ['key' => 'data', 'label' => 'Данные', 'icon' => 'swap', 'items' => [
                ['route' => 'admin.exchange.index', 'match' => ['admin.exchange.index', 'admin.exchange.check', 'admin.exchange.show'], 'label' => 'Экспорт / Импорт', 'icon' => 'swap', 'roles' => $both,
                    'keywords' => 'обмен json csv выгрузка загрузка история'],
                ['route' => 'admin.exchange.grid.index', 'match' => ['admin.exchange.grid', 'admin.exchange.grid.*'], 'label' => 'Таблица', 'icon' => 'grid', 'roles' => $both, 'keywords' => 'excel сетка'],
                ['route' => 'admin.import.index', 'match' => 'admin.import.*', 'label' => 'Матрица ставок', 'icon' => 'upload', 'roles' => $both, 'keywords' => 'excel xlsx депозиты'],
                ['route' => 'admin.exchange.tokens', 'label' => 'Токены API', 'icon' => 'key', 'roles' => $both, 'keywords' => 'агент api ключи'],
                ['route' => 'admin.harvest.index', 'match' => 'admin.harvest.*', 'label' => 'Сбор данных', 'icon' => 'download', 'roles' => $both, // A104
                    'badge' => fn () => Harvest::pending()->count(), 'keywords' => 'парсер сборщик карты пакеты тарифы проверка'],
                ['resource' => 'harvest-sources', 'keywords' => 'парсер сайты банков таблица'],
                ['route' => 'admin.currency.index', 'match' => 'admin.currency.*', 'label' => 'Курсы валют', 'icon' => 'coins', 'roles' => $both, 'keywords' => 'нацбанк usd eur'],
                ['route' => 'admin.macro.index', 'match' => 'admin.macro.*', 'label' => 'Ставка и инфляция', 'icon' => 'percent', 'roles' => $both, 'keywords' => 'ключевая базовая ставка инфляция цб нацбанк'], // A316
                ['route' => 'admin.flags.index', 'match' => 'admin.flags.*', 'label' => 'Флаги', 'icon' => 'globe', 'roles' => $both, 'keywords' => 'страны значки'],
                ['route' => 'admin.wordpress.index', 'match' => 'admin.wordpress.*', 'label' => 'Перенос с WordPress', 'icon' => 'download', 'roles' => $admin, 'keywords' => 'wp tsoy.in миграция картинки'],
                ['route' => 'admin.broken-images.index', 'match' => 'admin.broken-images.*', 'label' => 'Недостающие картинки', 'icon' => 'image', 'roles' => $both, 'keywords' => 'onedrive дзен битые картинки фото'], // A253
            ]],
            ['key' => 'ads', 'label' => 'Реклама', 'icon' => 'chart', 'items' => [
                ['route' => 'admin.ads.index', 'match' => 'admin.ads.*', 'label' => 'Обзор рекламы', 'icon' => 'chart', 'roles' => $both, 'keywords' => 'статистика показы клики ads.txt'],
                ['resource' => 'ad-campaigns', 'keywords' => 'реклама'],
                ['resource' => 'ad-creatives', 'keywords' => 'баннеры реклама'],
                ['resource' => 'ad-slots', 'label' => 'Места', 'keywords' => 'реклама'],
                ['resource' => 'code-snippets', 'keywords' => 'метрика adsense google analytics счётчики'],
            ]],
            ['key' => 'site', 'label' => 'Сайт', 'icon' => 'settings', 'items' => [
                ['route' => 'admin.settings.edit', 'match' => 'admin.settings.*', 'label' => 'Настройки', 'icon' => 'settings', 'roles' => $admin, // A590
                    'keywords' => 'название логотип фавикон подвал копирайт годы тема'],
                ['route' => 'admin.author.edit', 'match' => 'admin.author.*', 'label' => 'Автор и соцсети', 'icon' => 'user', 'roles' => $both, 'keywords' => 'донаты подписчики'],
                ['route' => 'admin.ticker.edit', 'match' => 'admin.ticker.*', 'label' => 'Бегущая строка', 'icon' => 'news', 'roles' => $both, 'keywords' => 'тикер'],
                ['resource' => 'redirects', 'keywords' => '301 ссылки'],
                ['route' => 'admin.changelog', 'match' => 'admin.changelog', 'label' => 'Версии', 'icon' => 'clock', 'roles' => $both, 'keywords' => 'changelog журнал изменений что нового релиз выпуск коммит деплой'], // A110
                ['route' => 'admin.sso.index', 'match' => 'admin.sso.*', 'label' => 'Вход через TSOY ID', 'icon' => 'key', 'roles' => $admin, 'keywords' => 'sso oidc tsoy id вход авторизация id.tsoy.my'], // A288
                ['route' => 'admin.chat.index', 'match' => 'admin.chat.*', 'label' => 'Чат поддержки', 'icon' => 'reply', 'roles' => $admin, 'keywords' => 'чат tajelo поддержка посетители сообщения виджет'], // A603
                ['route' => 'admin.group.index', 'match' => 'admin.group.*', 'label' => 'Группа TSOY', 'icon' => 'grid', 'roles' => $admin, 'keywords' => 'облако проекты группы tsoy id cloud xsatsu cv виджет'], // A503
                ['route' => 'admin.images.index', 'match' => 'admin.images.*', 'label' => 'Картинки', 'icon' => 'image', 'roles' => $admin, 'keywords' => 'webp сжатие фото конвертация скорость размер'], // A567
                ['route' => 'admin.mail.index', 'match' => 'admin.mail.*', 'label' => 'Почта', 'icon' => 'mail', 'roles' => $admin, 'keywords' => 'email письма smtp resend brevo рассылка no-reply'], // A461
                ['route' => 'admin.database.index', 'match' => 'admin.database.*', 'label' => 'База данных', 'icon' => 'layers', 'roles' => $admin, 'keywords' => 'mysql sqlite бэкап'],
            ]],
            ['key' => 'people', 'label' => 'Люди', 'icon' => 'users', 'items' => [
                ['resource' => 'users', 'keywords' => 'роли редакторы админы e-mail'],
            ]],
        ];
    }

    /** Пункт карты → готовый пункт меню (или null, если ресурса нет). */
    private function resolve(array $it): ?array
    {
        if ($key = $it['resource'] ?? null) {
            $r = $this->registry->all()[$key] ?? null;
            if (! $r) {
                return null;
            }

            return [
                'key' => $key, 'label' => $it['label'] ?? $r->label(), 'icon' => $r->icon(), 'roles' => $r->roles(),
                'url' => route('admin.resource.index', $key),
                'active' => request()->routeIs('admin.resource.*') && request()->route('key') === $key,
                'badge' => isset($it['badge']) ? ($it['badge'])() : 0,
                'keywords' => trim(($it['keywords'] ?? '').' '.$r->singular()), 'soon' => false,
            ];
        }

        $exists = Route::has($it['route']);

        return [
            'key' => $it['route'], 'label' => $it['label'], 'icon' => $it['icon'], 'roles' => $it['roles'],
            'url' => $exists ? route($it['route']) : null,
            'active' => $exists && request()->routeIs(...(array) ($it['match'] ?? $it['route'])),
            'badge' => $exists && isset($it['badge']) ? ($it['badge'])() : 0,
            'keywords' => $it['keywords'] ?? '', 'soon' => ! $exists,
        ];
    }
}
