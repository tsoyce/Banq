<?php

namespace App\Services\Exchange\Entities;

use App\Models\Perk;
use App\Models\PerkLink;
use App\Models\Post;
use App\Services\Exchange\Entity;
use App\Services\Exchange\ImportContext;
use App\Services\Exchange\RowError;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A367 · Плюшки в универсальном обмене: бизнес-залы, страховки, fast track, консьерж — файлом, таблицей, сбором данных и API.
 * Ключ — slug, иначе name. links — где плюшка есть: «card:slug» или объект {key, visits, unlimited, terms};
 * пришёл links — набор связей заменяется целиком (как в карточке плюшки, PerkLinksController).
 */
class PerkEntity extends Entity
{
    public function key(): string
    {
        return 'perks';
    }

    public function countryPath(): ?string
    {
        return 'country_id';
    }

    public function countryNullable(): bool
    {
        return true;
    }

    public function label(): string
    {
        return 'Плюшки';
    }

    public function description(): string
    {
        return 'Бизнес-залы, страховки, fast track, консьерж. Ключ — slug; если его нет — name. kind: '.implode(', ', array_keys(Perk::KINDS)).'. '
            .'links — где есть: ["card:halyk-visa-infinite", {"key": "card_tier:visa-infinite", "visits": 4, "unlimited": false, "terms": "для держателя"}]; '
            .'типы: '.implode(', ', Perk::LINKABLE).'. Пришёл links — связи заменяются целиком.';
    }

    public function aliases(): array
    {
        return ['perk', 'плюшки', 'плюшка', 'привилегии'];
    }

    public function fields(): array
    {
        return [
            'slug' => ['string', 'example' => 'priority-pass', 'rules' => 'max:160|alpha_dash'],
            'name' => ['string', 'example' => 'Priority Pass', 'rules' => 'max:160', 'aliases' => ['название']],
            'kind' => ['enum', 'values' => array_keys(Perk::KINDS), 'example' => 'lounge', 'aliases' => ['вид'],
                'parse' => fn ($s) => collect(Perk::KINDS)->search(fn ($k) => mb_strtolower($k[0]) === mb_strtolower(trim($s)) || mb_strtolower($k[1]) === mb_strtolower(trim($s))) ?: null],
            'provider' => ['string', 'desc' => 'оператор программы', 'example' => 'Collinson', 'rules' => 'max:160', 'aliases' => ['оператор']],
            'website' => ['string', 'rules' => 'max:255', 'aliases' => ['сайт']],
            'summary' => ['string', 'rules' => 'max:300', 'aliases' => ['кратко']],
            'description' => ['text', 'aliases' => ['описание']],
            'highlights' => ['list', 'desc' => 'короткие факты списком', 'aliases' => ['факты']],
            'country' => ['ref', 'desc' => 'код страны; пусто — для всех', 'aliases' => ['страна']],
            'is_active' => ['bool'],
            'sort' => ['int'],
            'links' => ['json', 'desc' => 'где есть плюшка: тип:slug или {key, visits, unlimited, terms}', 'example' => ['card:halyk-visa-infinite'], 'aliases' => ['связи', 'где есть']],
        ];
    }

    public function relations(): array
    {
        return ['links'];
    }

    public function find(array $row, ImportContext $ctx): ?Model
    {
        return isset($row['slug']) ? Perk::query()->where('slug', $row['slug'])->first()
            : (isset($row['name']) ? Perk::query()->where('name', $row['name'])->first() : throw new RowError('нужен slug или name'));
    }

    public function attributes(array $row, ImportContext $ctx, ?Model $existing): array
    {
        if (! $existing) {
            $row['name'] ?? throw new RowError('для новой плюшки нужен name');
            $row['kind'] ??= 'other';
        }
        if (array_key_exists('country', $row)) {
            $row['country_id'] = $row['country'] ? $ctx->country($row['country'])->id : null;
        }
        unset($row['country']);

        return $row;
    }

    protected function syncRelations(Model $model, array $relations, ImportContext $ctx): array
    {
        /** @var Perk $model */
        $before = $this->linkLabels($model);
        $want = [];
        foreach ((array) ($relations['links'] ?? []) as $item) {
            $item = is_array($item) ? $item : ['key' => (string) $item];
            $key = trim((string) ($item['key'] ?? ''));
            $type = strtok($key, ':');
            if (! in_array($type, Perk::LINKABLE, true)) {
                throw new RowError("links: «{$key}» — тип должен быть один из: ".implode(', ', Perk::LINKABLE));
            }
            $target = Post::resolveLink($key) ?? throw new RowError("links: «{$key}» не найдено");
            $want[$type.':'.$target->getKey()] = ['linkable_type' => $type, 'linkable_id' => $target->getKey(), 'terms' => ($item['terms'] ?? null) ?: null,
                'visits' => isset($item['visits']) && $item['visits'] !== '' ? (int) $item['visits'] : null, 'is_unlimited' => (bool) ($item['unlimited'] ?? false)];
        }
        $kept = [];
        foreach ($want as $attrs) {
            $kept[] = $model->links()->updateOrCreate(array_slice($attrs, 0, 2, true), array_slice($attrs, 2, null, true))->id;
        }
        $model->links()->whereNotIn('id', $kept ?: [0])->delete();
        $after = $this->linkLabels($model->load('links'));

        return $before === $after ? [] : ['links' => [implode(' | ', $before) ?: null, implode(' | ', $after) ?: null]];
    }

    private function linkLabels(Perk $p): array
    {
        return $p->links()->with('linkable')->get()->map(fn (PerkLink $l) => $l->linkable_type.':'.($l->linkable?->slug ?? '?')
            .($l->is_unlimited ? ' ∞' : ($l->visits ? ' ×'.$l->visits : '')).($l->terms ? ' ('.$l->terms.')' : ''))->sort()->values()->all();
    }

    public function newModel(): Model
    {
        return new Perk;
    }

    public function rowLabel(array $row): string
    {
        return $row['slug'] ?? $row['name'] ?? '?';
    }

    public function exportQuery(array $filters): Builder
    {
        return Perk::query()->with(['country', 'links.linkable'])->ordered()
            ->when($filters['country'] ?? null, fn ($q, $c) => $q->where(fn ($w) => $w->whereNull('country_id')->orWhereHas('country', fn ($x) => $x->where('code', strtoupper($c)))));
    }

    public function toRow(Model $m): array
    {
        /** @var Perk $m */
        return $this->exportFields($m, ['links']) + ['country' => $m->country?->code, 'links' => $m->links->filter(fn ($l) => $l->linkable)->map(fn (PerkLink $l) => array_filter([
            'key' => $l->linkable_type.':'.$l->linkable->slug, 'visits' => $l->visits, 'unlimited' => $l->is_unlimited ?: null, 'terms' => $l->terms,
        ], fn ($v) => $v !== null))->values()->all()];
    }
}
