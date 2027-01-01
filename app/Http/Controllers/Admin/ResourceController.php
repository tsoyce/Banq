<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Resource;
use App\Admin\ResourceRegistry;
use App\Http\Controllers\Controller;
use App\Models\DepositProduct;
use App\Services\Exchange\DataExchange;
use App\Services\Exchange\EntityRegistry;
use App\Services\Exchange\ImportOptions;
use App\Support\AdminScope;
use App\Support\StaffAccess;
use App\Support\Tariffs\ChangeLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * A24 · Универсальный CRUD админки по описанию ресурса (App\Admin\Resource):
 * список (поиск, фильтры, сортировка, пагинация, массовые действия, экспорт), создание, правка, удаление.
 * Ставки создаются через движок обмена — правило «новая ставка закрывает старую» действует и здесь.
 */
class ResourceController extends Controller
{
    public function __construct(private ResourceRegistry $registry, private AdminScope $scope) {}

    private function resource(Request $request, string $key): Resource
    {
        $r = $this->registry->get($key);
        abort_unless(StaffAccess::sees($request->user()?->role, $r->roles(), $r->key()), 403);

        return $r;
    }

    /** A46 · Базовый запрос ресурса в пределах стран: выбор в плашке ($selection) или права сотрудника. */
    private function scoped(Resource $r, bool $selection = true): \Illuminate\Database\Eloquent\Builder
    {
        return $this->scope->apply($r->query(), $r->countryScope(), $r->countryNullable(), $selection);
    }

    /** Запись — только из стран сотрудника (чужая страна — 404, как будто её нет). */
    private function find(Resource $r, string $id): Model
    {
        return $this->scope->apply(($r->model())::query(), $r->countryScope(), $r->countryNullable(), selection: false)->findOrFail($id);
    }

    /** A46 · Сохранить можно только в свои страны. */
    private function guardCountry(Resource $r, Model $model): void
    {
        if (! $this->scope->permits($model, $r->countryScope(), $r->countryNullable())) {
            throw \Illuminate\Validation\ValidationException::withMessages(['country_id' => 'Эта страна вам недоступна: вы работаете только со своими странами.']);
        }
    }

    public function index(Request $request, string $key): View
    {
        $r = $this->resource($request, $key);
        $perPage = in_array((int) $request->query('per'), [25, 50, 100, 200], true) ? (int) $request->query('per') : 25;
        $items = $r->applyRequest($this->scoped($r), $request)->paginate($perPage)->withQueryString();

        return view('admin.resource.index', [
            'resource' => $r, 'items' => $items, 'perPage' => $perPage, 'sort' => $r->sort($request),
            'activeFilters' => collect($r->filters())->keys()->filter(fn ($f) => $request->filled($f))->count() + ($request->filled('q') ? 1 : 0),
        ]);
    }

    public function create(Request $request, string $key): View
    {
        $r = $this->resource($request, $key);
        abort_unless($r->canCreate(), 403);

        return view($r->formView(), ['resource' => $r, 'model' => null, 'defaults' => $r->defaults($request)]);
    }

    /** A182 · Подстановка по значению поля (сайт банка, адрес ленты…): JSON {values: {поле ввода: значение}, message}. */
    public function lookup(Request $request, string $key, string $lookup): \Illuminate\Http\JsonResponse
    {
        $r = $this->resource($request, $key);
        $l = $r->lookups()[$lookup] ?? abort(404);
        $value = trim((string) $request->input('value'));
        if ($value === '') {
            return response()->json(['message' => 'Сначала заполните поле.'], 422);
        }
        $model = $request->filled('id') ? $this->find($r, (string) $request->input('id')) : null;
        try {
            $res = ($l['run'])($value, $request, $model);
        } catch (\Throwable $e) {
            report($e);
            $msg = $e instanceof \Illuminate\Http\Client\ConnectionException || $e instanceof \Illuminate\Http\Client\RequestException
                ? 'источник не ответил' : $e->getMessage();

            return response()->json(['message' => 'Не получилось: '.$msg], 422);
        }

        return response()->json(['values' => $r->lookupPayload($res['values'] ?? [], $model), 'message' => $res['message'] ?? 'Готово.',
            'upgrade' => array_map([\App\Admin\Resource::class, 'inputName'], $res['upgrade'] ?? [])]); // A241 · поля, где ссылку на чужой сайт можно заменить своим файлом
    }

    public function store(Request $request, string $key): RedirectResponse
    {
        $r = $this->resource($request, $key);
        abort_unless($r->canCreate(), 403);
        $data = $r->absorbUploads($request, $request->validate($r->rules(null))); // A54 · картинки

        if ($key === 'rates') {
            return $this->storeRate($request, $data);
        }

        $model = new ($r->model());
        $r->fill($model, $data);
        $r->saving($model, $data, $request);
        $this->guardCountry($r, $model); // A46
        $model->save();
        $r->saved($model, $data, $request); // A32

        return $this->afterSave($request, $r, $model, 'создан');
    }

    public function edit(Request $request, string $key, string $id): View
    {
        $r = $this->resource($request, $key);
        $model = $this->find($r, $id);
        abort_unless($r->canEdit($model), 404);

        return view($r->formView(), ['resource' => $r, 'model' => $model, 'defaults' => []]);
    }

    public function update(Request $request, string $key, string $id): RedirectResponse
    {
        $r = $this->resource($request, $key);
        $model = $this->find($r, $id);
        abort_unless($r->canEdit($model), 404);
        $data = $r->absorbUploads($request, $request->validate($r->rules($model)), $model); // A54 · картинки

        $r->fill($model, $data);
        $r->saving($model, $data, $request);
        $this->guardCountry($r, $model); // A46
        $changes = $r->exchangeEntity() ? collect($model->getDirty())->mapWithKeys(fn ($v, $f) => [$f => [$model->getOriginal($f), $v]])
            ->reject(fn ($c) => $c[0] == $c[1])->all() : []; // A331 · журнал правок тарифов
        $model->save();
        $r->saved($model, $data, $request); // A32
        if ($changes) {
            ChangeLog::record($r->exchangeEntity(), $model->getKey(), $changes, 'form', $request->user()->id);
        }

        return $this->afterSave($request, $r, $model, 'сохранён');
    }

    public function destroy(Request $request, string $key, string $id): RedirectResponse
    {
        $r = $this->resource($request, $key);
        abort_unless($r->canDelete(), 403);
        $model = $this->find($r, $id);
        if ($model->is($request->user())) {
            return back()->withErrors(['bulk' => 'Себя удалить нельзя.']);
        }
        try {
            $model->delete();
        } catch (QueryException) {
            return back()->withErrors(['bulk' => 'Нельзя удалить: на запись ссылаются другие данные (например, у страны есть банки).']);
        }

        return redirect()->route('admin.resource.index', $key)->with('status', 'Удалено: '.$r->title($model));
    }

    /** Массовое действие над отмеченными (ids[]) или над всем, что попало в фильтр (all=1). */
    public function bulk(Request $request, string $key): RedirectResponse|Response
    {
        $r = $this->resource($request, $key);
        $actions = $r->bulkActions() + ($r->exchangeEntity() ? ['export' => ['label' => 'Экспорт']] : []);
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys($actions))],
            'ids' => ['array'], 'ids.*' => ['integer'], 'all' => ['boolean'], 'format' => ['nullable', Rule::in(array_keys(DataExchange::FORMAT_LABELS))], // A46 · все форматы обмена
        ]);

        // all=1 — ровно тот запрос, что на экране (поиск и фильтры приходят из скрытых полей)
        $query = $request->boolean('all')
            ? $r->applyRequest($this->scoped($r), $request->duplicate(query: $request->input('filters', [])))
            : $this->scoped($r, selection: false)->whereKey($data['ids'] ?? []);
        $models = $query->limit(5000)->get();
        if ($models->isEmpty()) {
            return back()->withErrors(['bulk' => 'Ничего не выбрано.']);
        }

        if ($data['action'] === 'export') {
            $entity = app(EntityRegistry::class)->get($r->exchangeEntity());
            $format = app(DataExchange::class)->format($data['format'] ?? 'json');
            $body = $format->write([$entity->key() => $models->map(fn ($m) => $entity->toRow($m))->all()]);

            return response($body, 200, [
                'Content-Type' => $format->mime(),
                'Content-Disposition' => 'attachment; filename="'.$entity->key().'-'.now()->format('Ymd-His').'.'.$format->extension().'"',
            ]);
        }

        try {
            $message = ($actions[$data['action']]['run'])($models, $request);
        } catch (QueryException) {
            return back()->withErrors(['bulk' => 'Действие не выполнено: на часть записей ссылаются другие данные.']);
        }

        return back()->with('status', $message);
    }

    /** Новая ставка — через движок обмена: та же логика истории, что у импорта и API. */
    private function storeRate(Request $request, array $data): RedirectResponse
    {
        $product = $this->scope->apply(DepositProduct::query(), 'bank.country_id', selection: false)->findOrFail($data['deposit_product_id']); // A46
        $report = app(DataExchange::class)->import(['deposit_rates' => [array_filter([
            'product' => $product->slug, 'currency' => $data['currency'] ?? null, 'term_months' => $data['term_months'] ?? null,
            'amount_from' => $data['amount_from'] ?? null, 'amount_to' => $data['amount_to'] ?? null, 'rate' => $data['rate'],
            'effective_rate' => $data['effective_rate'] ?? null, 'valid_from' => $data['valid_from'] ?? null, 'source' => 'manual',
        ], fn ($v) => $v !== null && $v !== '')]], new ImportOptions(source: 'admin', userId: $request->user()->id, filename: 'admin-form', format: 'form'));

        $row = $report->rows[0] ?? null;
        if (($row['action'] ?? null) === 'error') {
            return back()->withInput()->withErrors(['rate' => $row['message']]);
        }
        $msg = match ($row['action'] ?? null) {
            'updated' => 'Новая ставка сохранена, прежняя закрыта — история сохранена.',
            'unchanged' => 'Такая ставка уже действует — ничего не изменилось.',
            default => 'Ставка добавлена.',
        };
        $back = $request->input('_back');

        return ($back && str_starts_with($back, url('/admin')) ? redirect($back) : redirect()->route('admin.resource.edit', ['deposits', $product->id]))->with('status', $msg);
    }

    private function afterSave(Request $request, Resource $r, Model $model, string $verb): RedirectResponse
    {
        $msg = ($verb === 'создан' ? 'Добавлено' : 'Сохранено').": «{$r->title($model)}»";

        return $request->input('_then') === 'new'
            ? redirect()->route('admin.resource.create', $r->key())->with('status', $msg)
            : redirect()->route('admin.resource.edit', [$r->key(), $model->getKey()])->with('status', $msg);
    }
}
