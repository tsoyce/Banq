<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Models\DataChange;
use App\Models\DepositProduct;
use App\Models\DepositRate;
use App\Models\Loan;
use App\Models\ServicePackage;
use App\Services\Exchange\EntityRegistry;
use App\Support\AdminScope;
use App\Support\Tariffs\ChangeLog;
use App\Support\Tariffs\TariffSheets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A320 · Тарифы таблицей: карты, пакеты, ставки вкладов, кредиты — строка на продукт, колонки по группам
 * (App\Support\Tariffs\TariffSheets). Клиент — тот же resources/js/sheet.js, строки и запись — через
 * GridController (движок обмена A39), здесь — вид, отметки недавних правок и история записи (A321).
 */
class TariffController extends Controller
{
    /** Сколько дней ячейка помечается как недавно изменённая. */
    public const RECENT_DAYS = 30;

    public function __construct(private EntityRegistry $registry, private AdminScope $scope) {}

    public function index(): RedirectResponse
    {
        return redirect()->route('admin.tariffs.show', 'cards');
    }

    public function show(string $kind): View
    {
        $sheet = $this->sheet($kind);
        $entity = $this->registry->get($sheet['entity']);
        $fields = $entity->fields();
        $country = $this->scope->selected();

        $columns = [];
        $groups = [];
        foreach ($sheet['groups'] as $g) {
            $groups[] = ['label' => $g['label'], 'span' => count($g['cols'])];
            foreach ($g['cols'] as $key => $c) {
                $f = $fields[$key];
                $columns[] = array_filter([
                    'key' => $key, 'type' => $f[0], 'label' => $c[0], 'unit' => $c['unit'] ?? null, 'w' => $c['w'] ?? null,
                    'group' => $g['label'], 'labels' => $c['labels'] ?? null, 'values' => $f['values'] ?? null,
                    'required' => ($f['required'] ?? false) ?: null, 'hint' => $f['desc'] ?? null,
                ], fn ($v) => $v !== null);
            }
        }

        return view('admin.tariffs.show', [
            'sheet' => $sheet, 'kind' => $kind, 'sheets' => TariffSheets::all(), 'counts' => $this->counts(),
            'config' => [
                'entity' => $sheet['entity'], 'label' => $sheet['label'], 'columns' => $columns, 'groups' => $groups,
                'frozen' => $sheet['frozen'], 'fixedRows' => ! $sheet['rows'], 'hasRates' => $sheet['current'] ?? false,
                'country' => $country?->code ?? '', 'currency' => $country?->symbol() ?? '',
                'rowsUrl' => route('admin.tariffs.rows', $kind),
                'saveUrl' => route('admin.exchange.grid.save', $sheet['entity']),
                'exportUrl' => route('admin.exchange.export'),
                'historyUrl' => route('admin.tariffs.history', [$kind, '__ID__']),
                'storeKey' => 'tariffs.'.$kind,
            ],
        ]);
    }

    /** Строки — как в общей таблице (GridController::rows) + отметки правок за RECENT_DAYS дней: {id: {поле: дата}}. */
    public function rows(Request $request, string $kind, GridController $grid): JsonResponse
    {
        $sheet = $this->sheet($kind);
        $request->query->set('country', $this->scope->code() ?? '');
        $data = $grid->rows($request, $sheet['entity'])->getData(true);

        $ids = array_column($data['rows'], '_id');
        $marks = [];
        if ($ids) {
            DataChange::query()->where('entity', $sheet['entity'])->where('created_at', '>=', now()->subDays(self::RECENT_DAYS))
                ->whereIn('record_id', $ids)->selectRaw('record_id, field, max(created_at) as at')->groupBy('record_id', 'field')
                ->get()->each(function ($c) use (&$marks) {
                    $marks[$c->record_id][$c->field] = substr((string) $c->at, 0, 10);
                });
        }

        // у ставок вклад — slug; на экране — название
        $display = [];
        if ($sheet['entity'] === 'deposit_rates' && $data['rows']) {
            $display['product'] = DepositProduct::query()->whereIn('slug', array_unique(array_column($data['rows'], 'product')))->pluck('name', 'slug')->all();
        }

        return response()->json($data + ['marks' => (object) $marks, 'display' => (object) $display], options: JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** История записи: правки полей (кто, откуда, было → стало); у ставки — ещё цепочка прежних ставок того же условия. */
    public function history(string $kind, int $id): JsonResponse
    {
        $sheet = $this->sheet($kind);
        $labels = collect($sheet['groups'])->flatMap(fn ($g) => collect($g['cols'])->map(fn ($c) => $c[0]))->all();

        $chain = [];
        $ids = [$id];
        if ($sheet['entity'] === 'deposit_rates' && ($rate = DepositRate::query()->find($id))) {
            $chain = DepositRate::query()->where('deposit_product_id', $rate->deposit_product_id)->where('currency', $rate->currency)
                ->where(fn ($q) => $rate->term_months === null ? $q->whereNull('term_months') : $q->where('term_months', $rate->term_months))
                ->where(fn ($q) => $rate->amount_from === null ? $q->whereNull('amount_from') : $q->where('amount_from', $rate->amount_from))
                ->orderByDesc('valid_from')->limit(24)->get(['id', 'rate', 'effective_rate', 'valid_from', 'valid_to', 'source']);
            $ids = $chain->pluck('id')->all() ?: [$id];
            $chain = $chain->map(fn ($r) => ['rate' => (float) $r->rate, 'effective' => $r->effective_rate !== null ? (float) $r->effective_rate : null,
                'from' => $r->valid_from?->toDateString(), 'to' => $r->valid_to?->toDateString(), 'current' => $r->valid_to === null])->all();
        }

        $changes = DataChange::query()->where('entity', $sheet['entity'])->whereIn('record_id', $ids)->with(['user:id,name', 'import:id,filename'])
            ->latest('created_at')->latest('id')->limit(60)->get()
            ->map(fn (DataChange $c) => [
                'field' => $c->field, 'label' => $labels[$c->field] ?? $c->field, 'old' => $c->old_value, 'new' => $c->new_value,
                'at' => $c->created_at?->toIso8601String(), 'ago' => $c->created_at?->diffForHumans(),
                'who' => $c->user?->name, 'source' => ChangeLog::SOURCES[$c->source] ?? $c->source, 'file' => $c->source === 'file' ? $c->import?->filename : null,
            ])->all();

        return response()->json(['changes' => $changes, 'chain' => $chain], options: JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function sheet(string $kind): array
    {
        return TariffSheets::find($kind) ?? abort(404);
    }

    /** Сколько продуктов в каждой таблице (в пределах страны админки) — для вкладок. */
    private function counts(): array
    {
        $code = $this->scope->code();
        $byCountry = fn (string $rel) => fn (Builder $q) => $code ? $q->whereHas($rel, fn ($w) => $w->where('code', $code)) : $q;

        return [
            'cards' => Card::query()->tap($byCountry('bank.country'))->count(),
            'packages' => ServicePackage::query()->tap($byCountry('bank.country'))->count(),
            'deposits' => DepositRate::query()->whereNull('valid_to')->tap($byCountry('product.bank.country'))->count(),
            'loans' => Loan::query()->tap($byCountry('bank.country'))->count(),
        ];
    }
}
