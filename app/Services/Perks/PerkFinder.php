<?php

namespace App\Services\Perks;

use App\Models\Bank;
use App\Models\Card;
use App\Models\CardTier;
use App\Models\PaymentSystem;
use App\Models\Perk;
use App\Models\PerkLink;
use App\Models\ServicePackage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A296 · Где какие плюшки.
 * forModel(): плюшки карты, пакета, банка, платёжной системы или уровня — свои и унаследованные:
 *   карта ← её уровни ← её платёжные системы; пакет ← карты пакета; банк ← его карты и пакеты; система ← её уровни.
 * holders(): у кого есть плюшка — для страницы /perks/{slug}; только то, что открыто на витрине в текущей стране.
 */
class PerkFinder
{
    /**
     * @return Collection<int, array{perk: Perk, terms: ?string, via: ?string, unlimited: bool}> одна строка на плюшку, своя связь — первой
     */
    public function forModel(Model $m): Collection
    {
        // [тип связи, id, подпись «через …» или формы счёта для сводки: [одна, две, пять]]
        $sources = match (true) {
            $m instanceof Card => [
                ['card', [$m->id], null],
                ...$m->tiers->map(fn ($t) => ['card_tier', [$t->id], 'через уровень '.$t->name])->all(),
                ...$m->paymentSystems->map(fn ($p) => ['payment_system', [$p->id], 'через '.$p->displayName()])->all(),
            ],
            $m instanceof ServicePackage => [
                ['package', [$m->id], null],
                ...$m->cards()->where('is_active', true)->get()->map(fn ($c) => ['card', [$c->id], 'с картой '.$c->name])->all(),
            ],
            $m instanceof Bank => [
                ['bank', [$m->id], null],
                ['card', $m->cards()->where('is_active', true)->pluck('id')->all(), ['карты', 'карт', 'карт']],
                ['package', $m->servicePackages()->where('is_active', true)->pluck('id')->all(), ['пакета', 'пакетов', 'пакетов']],
            ],
            $m instanceof PaymentSystem => [
                ['payment_system', [$m->id], null],
                ['card_tier', $m->tiers()->where('is_active', true)->pluck('id')->all(), ['уровня', 'уровней', 'уровней']],
            ],
            $m instanceof CardTier => [['card_tier', [$m->id], null]],
            default => [],
        };

        $out = collect();
        foreach ($sources as [$type, $ids, $via]) {
            if (! $ids) {
                continue;
            }
            $links = PerkLink::query()->where('linkable_type', $type)->whereIn('linkable_id', $ids)
                ->whereHas('perk', fn ($q) => $q->active()->forCountry())->with('perk')->get();
            if (is_array($via)) { // сводка: «у 3 карт»
                foreach ($links->groupBy('perk_id') as $perkId => $group) {
                    $n = $group->count();
                    $out[$perkId] ??= ['perk' => $group->first()->perk, 'terms' => $n === 1 ? $group->first()->termsLabel() : null,
                        'via' => 'у '.$n.' '.plural($n, ...$via), 'unlimited' => $group->contains('is_unlimited', true)];
                }

                continue;
            }
            foreach ($links as $l) {
                $out[$l->perk_id] ??= ['perk' => $l->perk, 'terms' => $l->termsLabel(), 'via' => $via, 'unlimited' => $l->is_unlimited];
            }
        }

        return $out->sortBy(fn ($x) => [array_search($x['perk']->kind, array_keys(Perk::KINDS), true), $x['via'] !== null, $x['perk']->sort, $x['perk']->name])->values();
    }

    /**
     * У кого есть плюшка, по видам: [тип => Collection<{model, terms, cards?}>].
     *
     * @return array<string, Collection>
     */
    public function holders(Perk $perk): array
    {
        $links = $perk->links()->get()->groupBy('linkable_type');
        $out = [];
        $pick = function (string $type, $query) use ($links, &$out) {
            $byId = ($links[$type] ?? collect())->keyBy('linkable_id');
            if ($byId->isEmpty()) {
                return;
            }
            $rows = $query->whereIn('id', $byId->keys())->get()->map(fn ($m) => ['model' => $m, 'link' => $byId[$m->id], 'terms' => $byId[$m->id]->termsLabel()]);
            if ($rows->isNotEmpty()) {
                $out[$type] = $rows->values();
            }
        };
        $pick('card', Card::query()->active()->inCountry()->with('bank')->orderBy('sort')->orderBy('name'));
        $pick('package', ServicePackage::query()->active()->inCountry()->with('bank')->orderBy('sort')->orderBy('name'));
        $pick('bank', Bank::query()->active()->inCountry()->orderBy('sort')->orderBy('name'));
        $pick('card_tier', CardTier::query()->where('is_active', true)->whereHas('paymentSystem', fn ($q) => $q->active())->with('paymentSystem')
            ->withCount(['cards' => fn ($q) => $q->active()->inCountry()])->orderByDesc('level'));
        $pick('payment_system', PaymentSystem::query()->active()->ordered());

        return $out;
    }

    /** Сколько карт и пакетов страны дают плюшку (своей связью или через уровень/систему) — для каталога. */
    public function reach(Perk $perk): int
    {
        $holders = $this->holders($perk);

        return ($holders['card'] ?? collect())->count() + ($holders['package'] ?? collect())->count()
            + ($holders['card_tier'] ?? collect())->sum(fn ($r) => $r['model']->cards_count);
    }
}
