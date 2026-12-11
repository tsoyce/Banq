<?php

namespace App\Admin\Resources;

use App\Admin\Resource;
use App\Models\Bank;
use App\Models\NewsSource;
use App\Support\AdminScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** A101 · Источники новостей рынка: лента или страница, страна, банк, интервал, модерация, фильтр слов, условия сайта. */
class NewsSourceResource extends Resource
{
    public function key(): string
    {
        return 'news-sources';
    }

    public function label(): string
    {
        return 'Источники новостей';
    }

    public function singular(): string
    {
        return 'источник';
    }

    public function model(): string
    {
        return NewsSource::class;
    }

    public function icon(): string
    {
        return 'globe';
    }

    public function description(): ?string
    {
        return 'RSS/Atom/JSON Feed или страница новостей. На сайт идут заголовок, анонс и ссылка; robots.txt соблюдается.';
    }

    public function query(): Builder
    {
        return NewsSource::query()->with(['country', 'bank'])->withCount(['items', 'items as pending_count' => fn ($q) => $q->where('status', 'pending')]);
    }

    public function countryScope(): ?string
    {
        return 'country_id';
    }

    public function countryNullable(): bool
    {
        return true;
    }

    public function search(): array
    {
        return ['name', 'url', 'site_url'];
    }

    public function defaultSort(): array
    {
        return ['sort', 'asc'];
    }

    public function filters(): array
    {
        return [
            'category' => ['label' => 'Тип', 'options' => NewsSource::CATEGORIES, 'apply' => fn ($q, $v) => $q->where('category', $v)],
            'state' => ['label' => 'Состояние', 'options' => ['active' => 'Включён', 'off' => 'Выключен', 'error' => 'С ошибкой'],
                'apply' => fn ($q, $v) => match ($v) { 'active' => $q->where('is_active', true), 'off' => $q->where('is_active', false), default => $q->whereIn('last_status', ['error', 'blocked']) }],
        ];
    }

    public function columns(): array
    {
        $status = ['ok' => ['ok', 'var(--ok)'], 'not_modified' => ['не менялась', 'var(--muted)'], 'error' => ['ошибка', 'var(--bad)'], 'blocked' => ['запрет robots.txt', 'var(--warn)']];

        return [
            ['key' => 'name', 'label' => 'Источник', 'sort' => 'name', 'render' => fn (NewsSource $s) => self::html('<span class="font-semibold">'.e($s->name).'</span>'
                .'<span class="block faint text-xs font-mono break-all">'.e(\Illuminate\Support\Str::limit($s->url, 70)).'</span>')],
            ['key' => 'category', 'label' => 'Тип', 'sort' => 'category', 'render' => fn (NewsSource $s) => trim((NewsSource::CATEGORIES[$s->category] ?? $s->category).($s->bank ? ' · '.$s->bank->displayName() : ''))],
            ['key' => 'country', 'label' => 'Страна', 'sort' => 'country_id', 'render' => fn (NewsSource $s) => self::html($s->country ? trim($s->country->flagImg().' '.e($s->country->code)) : '<span class="faint">все</span>')],
            ['key' => 'mode', 'label' => 'Публикация', 'render' => fn (NewsSource $s) => ['auto' => 'сразу', 'review' => 'после проверки', 'smart' => 'сам, спорное — на проверку'][$s->publish_mode] ?? $s->publish_mode], // A232
            ['key' => 'items', 'label' => 'Новостей', 'render' => fn (NewsSource $s) => self::html('<span class="tabular">'.$s->items_count.'</span>'.($s->pending_count ? ' <span class="chip !py-0 status-pending">'.$s->pending_count.' ждут</span>' : ''))],
            ['key' => 'last', 'label' => 'Последний сбор', 'sort' => 'last_fetched_at', 'render' => fn (NewsSource $s) => self::html(! $s->is_active ? '<span class="faint">выключен</span>'
                : ($s->last_fetched_at ? e($s->last_fetched_at->diffForHumans()).' · <span style="color: '.($status[$s->last_status][1] ?? 'inherit').'">'.e($status[$s->last_status][0] ?? $s->last_status).($s->last_status === 'ok' ? ', +'.$s->last_new : '').'</span>'
                .($s->last_error ? '<span class="block text-xs error">'.e(\Illuminate\Support\Str::limit($s->last_error, 90)).'</span>' : '') : '<span class="faint">ещё не было</span>'))],
        ];
    }

    public function fields(?Model $model = null): array
    {
        $scope = app(AdminScope::class);

        return [
            ['name' => 'name', 'label' => 'Название', 'group' => 'Источник', 'rules' => ['required', 'string', 'max:160'], 'placeholder' => 'Нацбанк Казахстана — пресс-релизы'],
            ['name' => 'kind', 'label' => 'Вид', 'group' => 'Источник', 'type' => 'select', 'options' => NewsSource::KINDS, 'default' => 'rss', 'rules' => ['required', 'in:rss,html']],
            ['name' => 'url', 'label' => 'Адрес ленты или страницы', 'group' => 'Источник', 'type' => 'url', 'span' => 2, 'rules' => ['required', 'url:http,https', 'max:1000'], 'help' => 'RSS, Atom, JSON Feed — вид определится сам'],
            ['name' => 'site_url', 'label' => 'Сайт', 'group' => 'Источник', 'type' => 'url', 'rules' => ['nullable', 'url:http,https', 'max:500']],
            ['name' => 'category', 'label' => 'Тип источника', 'group' => 'Источник', 'type' => 'select', 'options' => NewsSource::CATEGORIES, 'default' => 'media', 'rules' => ['required', 'in:'.implode(',', array_keys(NewsSource::CATEGORIES))]],
            ['name' => 'country_id', 'label' => 'Страна', 'group' => 'Источник', 'type' => 'select', 'options' => fn () => ['' => 'Все страны'] + $scope->countryQuery()->get()->mapWithKeys(fn ($c) => [$c->id => trim($c->flag.' '.$c->name)])->all(), 'rules' => ['nullable', 'integer', 'exists:countries,id']],
            ['name' => 'bank_id', 'label' => 'Банк', 'group' => 'Источник', 'type' => 'select', 'help' => 'для пресс-центра банка: каждая новость будет связана с ним',
                'options' => fn () => ['' => '—'] + $scope->apply(Bank::query()->orderBy('name'), 'country_id')->get()->mapWithKeys(fn ($b) => [$b->id => $b->displayName()])->all(), 'rules' => ['nullable', 'integer', 'exists:banks,id']],
            ['name' => 'language', 'label' => 'Язык', 'group' => 'Источник', 'placeholder' => 'ru', 'suggest' => \App\Support\Reference\CountryCatalog::LANGUAGES, 'rules' => ['nullable', 'string', 'max:8']],

            ['name' => 'is_active', 'label' => 'Собирать', 'group' => 'Сбор', 'type' => 'bool', 'default' => true],
            ['name' => 'publish_mode', 'label' => 'Публикация', 'group' => 'Сбор', 'type' => 'select', 'options' => \App\Services\News\NewsTriage::MODES, 'default' => 'smart', 'rules' => ['required', 'in:smart,auto,review'],
                'help' => 'новости не про банки и финансы не сохраняются ни в одном режиме'], // A232
            ['name' => 'respect_robots', 'label' => 'Соблюдать robots.txt', 'group' => 'Сбор', 'type' => 'bool', 'default' => true],
            ['name' => 'interval_minutes', 'label' => 'Как часто, мин', 'group' => 'Сбор', 'type' => 'number', 'default' => 60, 'rules' => ['required', 'integer', 'min:10', 'max:10080']],
            ['name' => 'max_age_days', 'label' => 'Не старше, дней', 'group' => 'Сбор', 'type' => 'number', 'default' => 14, 'rules' => ['required', 'integer', 'min:1', 'max:365']],
            ['name' => 'sort', 'label' => 'Порядок', 'group' => 'Сбор', 'type' => 'number', 'default' => 0, 'rules' => ['nullable', 'integer']],
            ['name' => 'include_words', 'label' => 'Только со словами', 'group' => 'Фильтр', 'type' => 'textarea', 'help' => 'через запятую; пусто — решает проверка темы (банки, финансы)', 'rules' => ['nullable', 'string', 'max:3000']],
            ['name' => 'exclude_words', 'label' => 'Без слов', 'group' => 'Фильтр', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:3000']],

            ['name' => 'config.item', 'label' => 'Карточка новости (CSS)', 'group' => 'HTML-страница', 'placeholder' => '.news-list .news-item', 'help' => 'только для вида «Страница»', 'rules' => ['nullable', 'string', 'max:300']],
            ['name' => 'config.title', 'label' => 'Заголовок', 'group' => 'HTML-страница', 'placeholder' => '.title', 'rules' => ['nullable', 'string', 'max:300']],
            ['name' => 'config.link', 'label' => 'Ссылка', 'group' => 'HTML-страница', 'placeholder' => 'a@href', 'help' => '«селектор@атрибут»', 'rules' => ['nullable', 'string', 'max:300']],
            ['name' => 'config.date', 'label' => 'Дата', 'group' => 'HTML-страница', 'placeholder' => 'time@datetime', 'rules' => ['nullable', 'string', 'max:300']],
            ['name' => 'config.summary', 'label' => 'Анонс', 'group' => 'HTML-страница', 'placeholder' => '.lead', 'rules' => ['nullable', 'string', 'max:300']],
            ['name' => 'config.image', 'label' => 'Картинка', 'group' => 'HTML-страница', 'placeholder' => 'img@src', 'rules' => ['nullable', 'string', 'max:300']],

            ['name' => 'terms_note', 'label' => 'Условия использования материалов', 'group' => 'Права', 'type' => 'textarea', 'span' => 2,
                'help' => 'что разрешает сайт (ссылка на правила, «с активной ссылкой» и т.п.) — для себя и модераторов', 'rules' => ['nullable', 'string', 'max:3000']],
        ];
    }

    /** A190 · Новый источник — для страны из плашки админки. */
    public function defaults(Request $request): array
    {
        return ['country_id' => app(\App\Support\AdminScope::class)->selected()?->id];
    }

    /** A184 · По адресу сайта находит ленту RSS, её название, язык и чей это сайт (банк, регулятор). */
    public function lookups(): array
    {
        return ['feed' => ['field' => 'url', 'label' => 'Найти ленту и заполнить', 'run' => fn (string $v) => app(\App\Services\Autofill\FeedFinder::class)->find($v)]];
    }

    public function saving(Model $m, array $data, Request $request): void
    {
        $m->auto_publish = $m->publish_mode === 'auto'; // A232 · старое поле — вслед за режимом
        $m->site_url ??= ($p = parse_url((string) $m->url)) ? ($p['scheme'] ?? 'https').'://'.($p['host'] ?? '') : null;
        if ($m->isDirty('url')) {
            [$m->etag, $m->last_modified, $m->fails] = [null, null, 0];
        }
    }

    public function editAside(Model $m): ?string
    {
        return view('admin.news.source-aside', ['source' => $m])->render();
    }

    public function bulkActions(): array
    {
        return [
            // A362 · «Собрать» у отмеченных — как у источников данных (A349): раньше только по одному в карточке или все сразу
            'run' => ['label' => 'Собрать', 'run' => function (Collection $m) {
                @set_time_limit(600);
                $news = app(\App\Services\News\NewsCollector::class);
                $runs = $m->map(fn (NewsSource $s) => $news->run($s, true));
                $new = $runs->sum('new');
                $failed = $runs->filter(fn ($r) => $r['error'])->count();

                return "Собрано из {$m->count()}: новых {$new}".($failed ? ", с ошибкой {$failed}" : '').($new ? ' — ждут проверки в «Новостях рынка»' : '');
            }],
            'on' => ['label' => 'Включить', 'run' => fn (Collection $m) => 'Включено: '.$m->each->update(['is_active' => true])->count()],
            'off' => ['label' => 'Выключить', 'run' => fn (Collection $m) => 'Выключено: '.$m->each->update(['is_active' => false])->count()],
            ...parent::bulkActions(),
        ];
    }

    /** A106 · «Собрать все сейчас» — сразу, с итогом по каждому источнику (ошибки сети видны). */
    public function headerActions(): array
    {
        return [['label' => 'Собрать все сейчас', 'url' => route('admin.news.run-all'), 'icon' => 'refill', 'post' => true]];
    }

    public function summary(): array
    {
        app(\App\Services\News\NewsCollector::class)->ensureFresh(); // A106 · без cron сбор идёт и от заходов в админку
        return ['Источников' => NewsSource::count(), 'Включено' => NewsSource::where('is_active', true)->count(), 'С ошибкой' => NewsSource::whereIn('last_status', ['error', 'blocked'])->count()];
    }
}
