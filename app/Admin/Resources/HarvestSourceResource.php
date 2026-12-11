<?php

namespace App\Admin\Resources;

use App\Admin\Resource;
use App\Models\Bank;
use App\Models\HarvestSource;
use App\Services\Exchange\EntityRegistry;
use App\Services\Harvest\HarvestManager;
use App\Support\AdminScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** A104 · Источники данных продуктов: файл обмена по адресу, таблица на странице банка, пакет в репозитории. */
class HarvestSourceResource extends Resource
{
    public function key(): string
    {
        return 'harvest-sources';
    }

    public function label(): string
    {
        return 'Источники данных';
    }

    public function singular(): string
    {
        return 'источник данных';
    }

    public function model(): string
    {
        return HarvestSource::class;
    }

    public function icon(): string
    {
        return 'download';
    }

    public function description(): ?string
    {
        return 'Собранное пишется в каталог только после проверки в «Сборе данных».';
    }

    public function query(): Builder
    {
        return HarvestSource::query()->with(['country', 'bank'])->withCount(['harvests as pending_count' => fn ($q) => $q->where('status', 'pending')]);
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
        return ['name', 'url'];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Источник', 'sort' => 'name', 'render' => fn (HarvestSource $s) => self::html('<span class="font-semibold">'.e($s->name).'</span><span class="block faint text-xs font-mono break-all">'.e(\Illuminate\Support\Str::limit((string) $s->url, 70)).'</span>')],
            ['key' => 'kind', 'label' => 'Вид', 'sort' => 'kind', 'render' => fn (HarvestSource $s) => (HarvestSource::KINDS[$s->kind] ?? $s->kind).($s->entity ? ' · '.$s->entity : '')],
            ['key' => 'bank', 'label' => 'Банк', 'render' => fn (HarvestSource $s) => $s->bank?->displayName() ?? '—'],
            ['key' => 'frequency', 'label' => 'Как часто', 'sort' => 'frequency', 'render' => fn (HarvestSource $s) => $s->is_active ? (HarvestSource::FREQUENCIES[$s->frequency] ?? $s->frequency) : 'выключен'],
            ['key' => 'last', 'label' => 'Последний сбор', 'sort' => 'last_run_at', 'render' => fn (HarvestSource $s) => self::html($s->last_run_at
                ? e($s->last_run_at->diffForHumans()).' · '.e(['pending' => 'на проверке', 'unchanged' => 'без изменений', 'error' => 'ошибка', 'blocked' => 'запрет robots.txt'][$s->last_status] ?? (string) $s->last_status)
                    .($s->last_error ? '<span class="block text-xs error">'.e(\Illuminate\Support\Str::limit($s->last_error, 90)).'</span>' : '')
                : '<span class="faint">ещё не было</span>')],
        ];
    }

    public function fields(?Model $model = null): array
    {
        $scope = app(AdminScope::class);
        $entities = collect(app(EntityRegistry::class)->all())->mapWithKeys(fn ($e, $k) => [$k => $e->label().' · '.$k])->all();

        return [
            ['name' => 'name', 'label' => 'Название', 'rules' => ['required', 'string', 'max:160'], 'placeholder' => 'Halyk — ставки по вкладам'],
            ['name' => 'kind', 'label' => 'Вид', 'type' => 'select', 'options' => HarvestSource::KINDS, 'default' => 'bundle', 'rules' => ['required', 'in:bundle,table,file']],
            ['name' => 'url', 'label' => 'Адрес или файл', 'span' => 2, 'rules' => ['required', 'string', 'max:1000'],
                'help' => 'файл обмена / страница с таблицей — https://…; пакет в репозитории — путь внутри database/data: '.implode(', ', array_slice(app(HarvestManager::class)->dataFiles(), 0, 6))],
            ['name' => 'country_id', 'label' => 'Страна', 'type' => 'select', 'options' => fn () => ['' => '—'] + $scope->countryQuery()->get()->mapWithKeys(fn ($c) => [$c->id => trim($c->flag.' '.$c->name)])->all(), 'rules' => ['nullable', 'integer', 'exists:countries,id']],
            ['name' => 'bank_id', 'label' => 'Банк', 'type' => 'select', 'help' => 'строкам без «bank» подставится этот банк',
                'options' => fn () => ['' => '—'] + $scope->apply(Bank::query()->orderBy('name'), 'country_id')->get()->mapWithKeys(fn ($b) => [$b->id => $b->displayName()])->all(), 'rules' => ['nullable', 'integer', 'exists:banks,id']],
            ['name' => 'frequency', 'label' => 'Как часто', 'type' => 'select', 'options' => HarvestSource::FREQUENCIES, 'default' => 'weekly', 'rules' => ['required', 'in:manual,daily,weekly']],
            ['name' => 'is_active', 'label' => 'Включён', 'type' => 'bool', 'default' => true],
            ['name' => 'respect_robots', 'label' => 'Соблюдать robots.txt', 'type' => 'bool', 'default' => true],
            ['name' => 'entity', 'label' => 'Сущность строк таблицы', 'group' => 'Таблица на странице', 'type' => 'select', 'options' => ['' => '—'] + $entities, 'rules' => ['nullable', 'string', 'max:40']],
            ['name' => 'config.selector', 'label' => 'Таблица (CSS)', 'group' => 'Таблица на странице', 'placeholder' => '#rates table', 'rules' => ['nullable', 'string', 'max:300']],
            ['name' => 'config.columns', 'label' => 'Колонки → поля', 'group' => 'Таблица на странице', 'type' => 'json', 'span' => 2,
                'help' => '{"Срок": "term_months", "Ставка": "rate", "ГЭСВ": "effective_rate"}; пусто — заголовки как есть', 'rules' => ['nullable']],
            ['name' => 'config.constants', 'label' => 'Постоянные поля', 'group' => 'Таблица на странице', 'type' => 'json', 'span' => 2,
                'help' => '{"product": "halyk-depozit", "currency": "KZT"}', 'rules' => ['nullable']],
            ['name' => 'config.percent', 'label' => 'Поля-числа («14,5 %» → 14.5)', 'group' => 'Таблица на странице', 'type' => 'list', 'rules' => ['nullable']],
            ['name' => 'config.skip_empty', 'label' => 'Пропускать строки без поля', 'group' => 'Таблица на странице', 'placeholder' => 'rate', 'rules' => ['nullable', 'string', 'max:40']],
            ['name' => 'config.format', 'label' => 'Формат файла', 'group' => 'Файл обмена', 'type' => 'select', 'options' => ['' => 'по расширению / содержимому'] + \App\Services\Exchange\DataExchange::FORMAT_LABELS, 'rules' => ['nullable', 'string']],
            ['name' => 'terms_note', 'label' => 'Условия сайта', 'type' => 'textarea', 'span' => 2, 'help' => 'что разрешает сайт банка; откуда данные', 'rules' => ['nullable', 'string', 'max:3000']],
        ];
    }

    public function saving(Model $m, array $data, Request $request): void
    {
        if ($m->kind !== 'file' && ! preg_match('#^https?://#i', (string) $m->url)) {
            throw ValidationException::withMessages(['url' => 'Нужен адрес https://…']);
        }
        if ($m->kind === 'table' && ! $m->entity) {
            throw ValidationException::withMessages(['entity' => 'Для таблицы выберите сущность строк']);
        }
    }

    /** A349 · «Собрать» выбранные источники из списка — раньше кнопка была только в карточке источника и в «Сборе данных». */
    public function bulkActions(): array
    {
        return [
            'run' => ['label' => 'Собрать', 'run' => function (Collection $models) {
                @set_time_limit(600);
                $n = ['pending' => 0, 'unchanged' => 0, 'error' => 0];
                foreach ($models as $source) {
                    $r = app(HarvestManager::class)->run($source);
                    $n[$r['status'] === 'pending' ? 'pending' : ($r['status'] === 'unchanged' ? 'unchanged' : 'error')]++;
                }

                return 'Собрано: на проверку '.$n['pending'].', без изменений '.$n['unchanged'].($n['error'] ? ', с ошибкой '.$n['error'] : '').'. Проверить и применить — в «Сборе данных».';
            }],
            // A362 · включить/выключить разом — как у источников новостей
            'on' => ['label' => 'Включить', 'run' => fn (Collection $m) => 'Включено: '.$m->each->update(['is_active' => true])->count()],
            'off' => ['label' => 'Выключить', 'run' => fn (Collection $m) => 'Выключено: '.$m->each->update(['is_active' => false])->count()],
            ...parent::bulkActions(),
        ];
    }

    public function editAside(Model $m): ?string
    {
        return view('admin.harvest.source-aside', ['source' => $m])->render();
    }
}
