<?php

namespace App\Http\Controllers;

use App\Models\Perk;
use App\Services\Perks\PerkFinder;
use App\Services\Ratings\AuthorPlaces;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A307 · Плюшки на витрине: каталог /perks (вкладки по видам) и страница программы /perks/{slug} — у каких карт, пакетов и банков есть. */
class PerkController extends Controller
{
    public function __construct(private PerkFinder $finder) {}

    public function index(Request $request): View
    {
        $perks = Perk::query()->active()->forCountry()->ordered()->get()
            ->each(fn (Perk $p) => $p->setAttribute('reach', $this->finder->reach($p)));
        $kind = array_key_exists((string) $request->query('kind'), Perk::KINDS) ? (string) $request->query('kind') : null;

        return view('perks.index', [
            'perks' => $kind ? $perks->where('kind', $kind)->values() : $perks,
            'counts' => $perks->countBy('kind'),
            'total' => $perks->count(),
            'kind' => $kind,
        ]);
    }

    public function show(Perk $perk, AuthorPlaces $places): View
    {
        abort_unless($perk->is_active, 404);
        abort_if($perk->country_id && country() && $perk->country_id !== country()->id, 404);

        return view('perks.show', [
            'perk' => $perk,
            'holders' => $this->finder->holders($perk),
            'same' => Perk::query()->active()->forCountry()->where('kind', $perk->kind)->whereKeyNot($perk->id)->ordered()->take(6)->get(),
            'places' => $places->for($perk),
        ]);
    }
}
