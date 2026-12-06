<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\MacroRate;
use App\Services\Macro\MacroIndicators;
use App\Support\AdminScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/** A316 · Админка → Ставка и инфляция: по стране — источник и статус, «обновить сейчас», ручной ввод и история значений. */
class MacroController extends Controller
{
    public function index(MacroIndicators $macro, AdminScope $scope): View
    {
        $countries = $scope->apply(Country::query()->active()->ordered(), 'id')->get()->map(fn (Country $c) => [
            'country' => $c,
            'provider' => $macro->provider($c),
            'status' => $macro->lastStatus($c),
            'board' => $macro->board($c),
            'history' => MacroRate::query()->where('country_id', $c->id)->orderByDesc('date')->orderBy('indicator')->limit(30)->get(),
        ]);

        return view('admin.macro.index', ['countries' => $countries, 'labels' => fn (Country $c) => collect(MacroIndicators::INDICATORS)->mapWithKeys(fn ($v, $k) => [$k => $macro->label($c, $k)])->all()]);
    }

    public function store(Request $request, Country $country, MacroIndicators $macro, AdminScope $scope): RedirectResponse
    {
        abort_unless($scope->permits($country, 'id'), 403);
        $request->merge(['value' => str_replace([',', ' '], ['.', ''], (string) $request->input('value'))]); // «9,4» → 9.4
        $data = $request->validate([
            'indicator' => ['required', Rule::in(array_keys(MacroIndicators::INDICATORS))],
            'value' => ['required', 'numeric', 'min:-50', 'max:1000'],
            'date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $monthly = $data['indicator'] !== 'key_rate';
        $date = $monthly ? \Illuminate\Support\Carbon::parse($data['date'])->startOfMonth()->toDateString() : $data['date'];
        $macro->put($country, $data['indicator'], (float) $data['value'], $date, $monthly, $data['note'] ?? null);

        return back()->with('status', $macro->label($country, $data['indicator']).': сохранено');
    }

    public function sync(Country $country, MacroIndicators $macro, AdminScope $scope): RedirectResponse
    {
        abort_unless($scope->permits($country, 'id'), 403);
        @set_time_limit(120);
        try {
            $n = $macro->sync($country);
        } catch (Throwable $e) {
            return back()->withErrors(['sync' => $macro->provider($country)?->short().' не ответил: '.$e->getMessage()]);
        }

        return back()->with('status', $n ? 'Новых значений: '.$n : 'Новых значений нет');
    }

    public function destroy(MacroRate $rate, AdminScope $scope): RedirectResponse
    {
        abort_unless($scope->permits($rate, 'country_id'), 403);
        $rate->delete();

        return back()->with('status', 'Значение удалено');
    }
}
