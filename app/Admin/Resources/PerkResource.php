<?php

namespace App\Admin\Resources;

use App\Admin\Resource;
use App\Models\Country;
use App\Models\Perk;
use App\Models\PerkLink;
use App\Services\Ratings\AuthorSubjects;
use App\Support\Reference\PerkCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** A308 · Плюшки в админке: программы бизнес-залов, страховки, fast track, консьерж. Справа — где есть плюшка и на каких условиях. */
class PerkResource extends Resource
{
    public function key(): string
    {
        return 'perks';
    }

    public function label(): string
    {
        return 'Плюшки';
    }

    public function singular(): string
    {
        return 'плюшку';
    }

    public function model(): string
    {
        return Perk::class;
    }

    /** A367 · «Экспорт» в списке и обмен файлом, таблицей, сбором данных. */
    public function exchangeEntity(): ?string
    {
        return 'perks';
    }

    public function icon(): string
    {
        return 'gift';
    }

    public function countryScope(): ?string
    {
        return 'country_id';
    }

    public function countryNullable(): bool
    {
        return true;
    }

    public function query(): Builder
    {
        return Perk::query()->with('country')->withCount('links');
    }

    public function search(): array
    {
        return ['name', 'provider', 'slug'];
    }

    public function defaultSort(): array
    {
        return ['sort', 'asc'];
    }

    public function filters(): array
    {
        return ['kind' => ['label' => 'Вид', 'options' => array_map(fn ($k) => $k[0], Perk::KINDS), 'apply' => fn ($q, $v) => $q->where('kind', $v)]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Плюшка', 'sort' => 'name', 'render' => fn (Perk $p) => self::html('<span class="flex items-center gap-3">'.view('perks._mark', ['perk' => $p, 'c' => '!w-9 !h-9'])->render().'<span><b>'.e($p->name).'</b><span class="faint text-xs block">'.e($p->provider ?? '').'</span></span></span>')],
            ['key' => 'kind', 'label' => 'Вид', 'sort' => 'kind', 'render' => fn (Perk $p) => $p->kindLabel()],
            ['key' => 'country', 'label' => 'Страна', 'render' => fn (Perk $p) => $p->country ? $p->country->flag.' '.$p->country->name : 'все'],
            ['key' => 'links', 'label' => 'Где есть', 'sort' => 'links_count', 'render' => fn (Perk $p) => self::html('<span class="tabular">'.$p->links_count.'</span>')],
            ['key' => 'is_active', 'label' => 'На сайте', 'sort' => 'is_active', 'render' => fn (Perk $p) => $p->is_active ? 'да' : 'нет'],
        ];
    }

    public function presets(?Model $m = null): ?array
    {
        $taken = Perk::query()->pluck('slug')->flip();
        $items = [];
        foreach (PerkCatalog::ALL as $slug => $p) {
            $items[$slug] = [
                'label' => $p['name'], 'hint' => (Perk::KINDS[$p['kind']][1] ?? '').(isset($p['provider']) ? ' · '.$p['provider'] : ''),
                'search' => $p['provider'] ?? '', 'taken' => $m?->slug !== $slug && $taken->has($slug),
                'values' => $p + ['slug' => $slug, 'provider' => null, 'website' => null],
            ];
        }

        return ['label' => 'Выбрать из справочника', 'placeholder' => 'Priority Pass, LoungeKey, страховка…', 'items' => $items,
            'help' => 'Подставятся вид, название, оператор и сайт. Число залов и условия впишите сами.'];
    }

    public function fields(?Model $model = null): array
    {
        return [
            ['name' => 'kind', 'label' => 'Вид', 'type' => 'select', 'rules' => ['required', Rule::in(array_keys(Perk::KINDS))], 'options' => array_map(fn ($k) => $k[1], Perk::KINDS), 'default' => 'lounge'],
            ['name' => 'name', 'label' => 'Название', 'rules' => ['required', 'string', 'max:160'], 'placeholder' => 'Priority Pass'],
            ['name' => 'slug', 'label' => 'Адрес', 'help' => 'пусто — из названия', 'slug_from' => 'name', 'rules' => ['nullable', 'alpha_dash', 'max:120', Rule::unique('perks')->ignore($model)]],
            ['name' => 'provider', 'label' => 'Оператор', 'rules' => ['nullable', 'string', 'max:160'], 'placeholder' => 'Collinson'],
            ['name' => 'website', 'label' => 'Сайт', 'type' => 'url', 'rules' => ['nullable', 'url', 'max:255']],
            ['name' => 'logo', 'label' => 'Логотип', 'type' => 'image', 'round' => true, 'empty' => 'буквы', 'span' => 2],
            ['name' => 'summary', 'label' => 'Коротко', 'span' => 2, 'rules' => ['nullable', 'string', 'max:300'], 'placeholder' => 'Одна фраза для каталога'],
            ['name' => 'highlights', 'label' => 'Факты', 'type' => 'list', 'span' => 2, 'help' => 'по одному в строке', 'placeholder' => "1 500+ залов\nГость — платно"],
            ['name' => 'description', 'label' => 'Описание', 'type' => 'textarea', 'span' => 2, 'rules' => ['nullable', 'string', 'max:10000']],
            ['name' => 'country_id', 'label' => 'Страна', 'type' => 'select', 'help' => 'пусто — для всех стран', 'rules' => ['nullable', 'integer', 'exists:countries,id'],
                'options' => fn () => app(\App\Support\AdminScope::class)->countryQuery()->get()->mapWithKeys(fn (Country $c) => [$c->id => $c->flag.' '.$c->name])->all()],
            ['name' => 'sort', 'label' => 'Порядок', 'type' => 'number', 'rules' => ['nullable', 'integer', 'min:0'], 'default' => 500],
            ['name' => 'is_active', 'label' => 'На сайте', 'type' => 'bool', 'default' => true],
        ];
    }

    public function fill(Model $m, array $data): void
    {
        parent::fill($m, $data);
        $m->sort ??= 500;
    }

    public function editAside(Model $m): ?string
    {
        $rows = $m->links()->with('linkable')->get()->filter(fn (PerkLink $l) => $l->linkable)->map(fn (PerkLink $l) => [
            'key' => $l->linkable_type.':'.$l->linkable->slug,
            'label' => \App\Models\Post::LINK_LABELS[$l->linkable_type] ?? $l->linkable_type,
            'title' => AuthorSubjects::name($l->linkable),
            'sub' => match ($l->linkable_type) {
                'card', 'package' => $l->linkable->bank?->displayName(),
                'card_tier' => $l->linkable->paymentSystem?->displayName(),
                default => '',
            },
            'terms' => (string) $l->terms, 'visits' => $l->visits ?? '', 'unlimited' => $l->is_unlimited,
        ])->values();

        return view('admin.resource.aside-perk', ['perk' => $m, 'rows' => $rows])->render();
    }

    public function publicUrl(Model $m): ?string
    {
        return $m->is_active ? route('perks.show', $m) : null;
    }

    public function summary(): array
    {
        return ['Плюшек' => Perk::count(), 'Привязок' => PerkLink::count()];
    }
}
