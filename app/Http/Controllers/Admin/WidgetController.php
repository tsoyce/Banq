<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\Widget;
use App\Support\AdminScope;
use App\Widgets\WidgetRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A63 · Админка → Контент → Виджеты: состав и порядок меню (шапка, боковое) и блоков главной (верх, колонка, правая колонка).
 * Зона сохраняется целиком (порядок = порядок строк). «Сбросить» — удалить строки зоны: витрина вернётся к набору по умолчанию.
 * Поверхности общие для всего сайта, поэтому сотрудник с ограничением по странам экран не видит (403).
 */
class WidgetController extends Controller
{
    public function __construct(private WidgetRegistry $registry) {}

    public function index(Request $request, AdminScope $scope): View
    {
        abort_if($scope->isRestricted(), 403, 'Виджеты общие для всего сайта — их меняет сотрудник без ограничения по странам.');
        $areas = $this->registry->areas();
        $area = array_key_exists((string) $request->query('area'), $areas) ? $request->query('area') : array_key_first($areas);
        $stored = $this->registry->stored($area);

        $rows = $stored
            ? $stored->map(fn (Widget $w) => ['type' => $w->type, 'title' => (string) $w->title, 'settings' => $this->registry->settings($w->type, $w->settings), 'is_active' => $w->is_active, 'country_id' => $w->country_id])->values()->all()
            : array_map(fn ($r) => ['type' => $r['type'], 'title' => (string) $r['title'], 'settings' => $r['settings'], 'is_active' => true, 'country_id' => null], $this->registry->defaultRows($area));

        $types = collect($this->registry->typesFor($area))->map(fn ($t, $k) => [
            'key' => $k, 'label' => $t[0], 'icon' => $t[1], 'hint' => $t[3],
            'fields' => array_map(fn ($f) => array_merge($f, ['options' => isset($f['options']) ? $this->registry->options($f) : null]), $t[4]),
            'defaults' => $this->registry->settings($k, []),
        ])->all();

        return view('admin.widgets.index', [
            'areas' => $areas, 'area' => $area, 'rows' => $rows, 'types' => $types, 'isDefault' => $stored === null,
            'countries' => Country::query()->ordered()->get(['id', 'name', 'code']),
            'counts' => Widget::query()->selectRaw('area, count(*) as n')->groupBy('area')->pluck('n', 'area'),
        ]);
    }

    public function save(Request $request, AdminScope $scope, string $area): RedirectResponse
    {
        abort_if($scope->isRestricted(), 403);
        abort_unless(array_key_exists($area, $this->registry->areas()), 404);
        $rows = json_decode((string) $request->input('rows', '[]'), true);
        if (! is_array($rows) || count($rows) > 60) {
            throw ValidationException::withMessages(['rows' => 'Список виджетов не прочитан — обновите страницу.']);
        }

        $types = $this->registry->typesFor($area);
        $countries = Country::query()->pluck('id')->all();
        $clean = [];
        foreach (array_values($rows) as $i => $r) {
            $type = (string) ($r['type'] ?? '');
            if (! isset($types[$type])) {
                throw ValidationException::withMessages(['rows' => "Строка ".($i + 1).": вид «{$type}» не подходит этой зоне."]);
            }
            $country = $r['country_id'] ?? null;
            $country = $country === null || $country === '' ? null : (int) $country;
            if ($country !== null && ! in_array($country, $countries, true)) {
                throw ValidationException::withMessages(['rows' => 'Строка '.($i + 1).': нет такой страны.']);
            }
            $clean[] = [
                'area' => $area, 'type' => $type, 'sort' => $i, 'country_id' => $country,
                'title' => mb_substr(trim((string) ($r['title'] ?? '')), 0, 160) ?: null,
                'is_active' => (bool) ($r['is_active'] ?? true),
                'settings' => $this->settings($type, (array) ($r['settings'] ?? []), $i + 1),
            ];
        }

        DB::transaction(function () use ($area, $clean) {
            Widget::query()->where('area', $area)->delete();
            foreach ($clean as $row) {
                Widget::query()->create($row);
            }
        });
        $this->registry->flush();

        return redirect()->route('admin.widgets.index', ['area' => $area])->with('status', 'Виджеты сохранены — на сайте уже новый порядок');
    }

    public function reset(Request $request, AdminScope $scope, string $area): RedirectResponse
    {
        abort_if($scope->isRestricted(), 403);
        abort_unless(array_key_exists($area, $this->registry->areas()), 404);
        Widget::query()->where('area', $area)->delete();
        $this->registry->flush();

        return redirect()->route('admin.widgets.index', ['area' => $area])->with('status', 'Зона вернулась к набору по умолчанию');
    }

    /** Настройки вида: только известные поля, по их типу и границам. */
    private function settings(string $type, array $in, int $n): array
    {
        $out = [];
        foreach ($this->registry->types()[$type][4] as $f) {
            $v = $in[$f['name']] ?? ($f['default'] ?? null);
            $out[$f['name']] = match ($f['type']) {
                'number' => max($f['min'] ?? 0, min($f['max'] ?? 1000, (int) $v)),
                'bool' => filter_var($v, FILTER_VALIDATE_BOOLEAN),
                'select' => $this->option($f, $v, $n),
                'url' => $this->url((string) $v, $f['label'], $n),
                'textarea' => mb_substr((string) $v, 0, 20000),
                default => mb_substr(trim((string) $v), 0, 300),
            };
        }

        return $out;
    }

    private function option(array $f, mixed $v, int $n): string
    {
        $options = $this->registry->options($f);
        if (! array_key_exists((string) $v, $options)) {
            throw ValidationException::withMessages(['rows' => "Строка {$n}: «{$f['label']}» — нет такого варианта."]);
        }

        return (string) $v;
    }

    private function url(string $v, string $label, int $n): string
    {
        $v = trim($v);
        if ($v !== '' && ! preg_match('~^(/(?!/)|https?://|#)~i', $v)) {
            throw ValidationException::withMessages(['rows' => "Строка {$n}: «{$label}» — адрес должен начинаться с /, # или http(s)://"]);
        }

        return mb_substr($v, 0, 500);
    }
}
