<?php

namespace App\Http\Controllers;

use App\Models\CardTier;
use App\Models\PaymentSystem;
use App\Services\Cards\CardCatalog;
use Illuminate\View\View;

/** A33 · Каталог платёжных систем и страница системы: уровни карт с привилегиями, карты банков текущей страны. A220 — лестница и матрица уровней. */
class PaymentSystemController extends Controller
{
    public function __construct(private CardCatalog $catalog) {}

    public function index(): View
    {
        $here = $this->catalog->systems()->pluck('cards_here', 'id');
        $systems = PaymentSystem::query()->active()->ordered()->with('tiers')->get()
            ->each(fn ($p) => $p->setAttribute('cards_here', (int) ($here[$p->id] ?? 0)));

        return view('payment-systems.index', [
            'systems' => $systems,
            'total' => $this->catalog->all()->count(),
            'scopes' => $systems->groupBy('scope'),
        ]);
    }

    public function show(PaymentSystem $system): View
    {
        abort_unless($system->is_active, 404);
        $system->load('tiers');
        $cards = $this->catalog->all()->filter(fn ($c) => $c->paymentSystems->contains('id', $system->id))->values();
        $offers = $this->catalog->sort($cards->map(fn ($c) => $this->catalog->offer($c)), 'score')->values();

        // A220 · по уровню — сколько карт и какие банки их выпускают
        $byTier = [];
        foreach ($cards as $c) {
            foreach ($c->tiers->where('payment_system_id', $system->id) as $t) {
                $byTier[$t->id]['cards'] = ($byTier[$t->id]['cards'] ?? 0) + 1;
                $byTier[$t->id]['banks'][$c->bank->id] = $c->bank;
            }
        }

        // A220 · лестницы физлиц и бизнеса: уровни по месту в линейке и матрица привилегий «строка × уровень»
        $ladders = $system->tiers->where('is_active', true)
            ->each(fn ($t) => $t->setRelation('paymentSystem', $system))
            ->groupBy(fn ($t) => $t->isBusiness() ? 'business' : 'personal')
            ->sortKeysUsing(fn ($a, $b) => $a === 'personal' ? -1 : 1)
            ->map(function ($tiers) {
                $tiers = $tiers->sortBy([['level', 'asc'], ['sort', 'asc']])->values();
                $rows = [];
                foreach ($tiers as $t) {
                    foreach ($t->privileges ?? [] as $p) {
                        [$title, $detail] = CardTier::splitPrivilege($p);
                        $rows[$title][$t->id] = $detail ?? true;
                    }
                }
                // «новое на этой ступени» — то, чего не было у предыдущего уровня
                $prev = [];
                $fresh = $tiers->mapWithKeys(function ($t) use (&$prev) {
                    $now = array_map(fn ($p) => implode(': ', array_filter(CardTier::splitPrivilege($p))), $t->privileges ?? []);
                    $new = array_values(array_diff($now, $prev));
                    $prev = $now;

                    return [$t->id => $new];
                });

                return ['tiers' => $tiers, 'rows' => $rows, 'fresh' => $fresh];
            });

        return view('payment-systems.show', [
            'system' => $system,
            'offers' => $offers,
            'byTier' => $byTier,
            'ladders' => $ladders,
            'banks' => $cards->pluck('bank')->unique('id')->values(),
            'others' => PaymentSystem::query()->active()->ordered()->whereKeyNot($system->id)->limit(8)->get(),
        ]);
    }
}
