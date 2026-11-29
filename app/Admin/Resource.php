<?php

namespace App\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A24 · Ресурс админки: одно описание → список с поиском, фильтрами, сортировкой, пагинацией,
 * массовыми действиями, экспортом выбранного и форма создания/правки.
 * Контроллер — App\Http\Controllers\Admin\ResourceController, шаблоны — resources/views/admin/resource/*.
 * Новый раздел (карты, кредиты) = новый класс в App\Admin\Resources + строка в ResourceRegistry.
 *
 * Поле формы: ['name', 'label', 'type' => text|textarea|number|decimal|select|bool|color|date|datetime (A37)|list|json|password|email|url|checks (A32: набор флажков),
 *              'virtual' => true (A32: не атрибут модели — значение 'value' => fn (Model), запись — в saved()),
 *              'rules' => [...], 'options' => [v => label] | Closure, 'help', 'span' => 2, 'group' => 'Основное', 'placeholder'].
 * Имя с точкой (regulator.short) пишется внутрь JSON-поля модели.
 * Колонка: ['key', 'label', 'sort' => 'db_column'|null, 'render' => fn (Model) => string|HtmlString, 'class'].
 */
abstract class Resource
{
    /** Сегмент URL: /admin/{key}. */
    abstract public function key(): string;

    abstract public function label(): string;

    /** Подпись одной записи: «банк», «вклад». */
    abstract public function singular(): string;

    /** @return class-string<Model> */
    abstract public function model(): string;

    abstract public function columns(): array;

    abstract public function fields(?Model $model = null): array;

    /** Иконка из partials.icon. */
    public function icon(): string
    {
        return 'grid';
    }

    public function description(): ?string
    {
        return null;
    }

    /** Базовый запрос списка (жадные загрузки, счётчики). */
    public function query(): Builder
    {
        return ($this->model())::query();
    }

    /**
     * A46 · Где у записи страна: 'id' (сами страны), 'country_id', 'bank.country_id'… null — ресурс без страны.
     * По нему список сужается фильтром страны в плашке админки, а сотрудник со своими странами не видит и не сохраняет чужое.
     */
    public function countryScope(): ?string
    {
        return null;
    }

    /** A46 · Запись без страны (null) — общая, видна при любом выборе. */
    public function countryNullable(): bool
    {
        return false;
    }

    /** Колонки поиска (LIKE) или Closure($q, $term). */
    public function search(): array|\Closure
    {
        return ['name'];
    }

    /** Фильтры: name => ['label', 'options' => [v => label], 'apply' => fn (Builder, $value)]. */
    public function filters(): array
    {
        return [];
    }

    public function defaultSort(): array
    {
        return ['id', 'desc'];
    }

    /**
     * Массовые действия: key => ['label', 'run' => fn (Collection $models, Request) => string (сообщение), 'danger' => bool, 'confirm' => текст].
     */
    public function bulkActions(): array
    {
        return $this->canDelete() ? ['delete' => [
            'label' => 'Удалить', 'danger' => true, 'confirm' => 'Удалить выбранное безвозвратно?',
            'run' => fn (Collection $models) => 'Удалено: '.$models->each->delete()->count(),
        ]] : [];
    }

    /** Ключ сущности обмена данными (App\Services\Exchange) — даёт «Экспорт» и «Экспорт выбранного» в любом формате обмена. */
    public function exchangeEntity(): ?string
    {
        return null;
    }

    public function canCreate(): bool
    {
        return true;
    }

    public function canEdit(Model $m): bool
    {
        return true;
    }

    public function canDelete(): bool
    {
        return true;
    }

    /** Кто видит ресурс: роли. */
    public function roles(): array
    {
        return ['admin', 'editor'];
    }

    public function title(Model $m): string
    {
        return (string) ($m->getAttribute('name') ?? '#'.$m->getKey());
    }

    /** Дополнительный блок под формой правки (например, ставки вклада). */
    public function editAside(Model $m): ?string
    {
        return null;
    }

    /** A37 · Шаблон формы создания/правки (у публикаций — свой редактор). */
    public function formView(): string
    {
        return 'admin.resource.form';
    }

    /** Ссылка «на сайте». */
    public function publicUrl(Model $m): ?string
    {
        return null;
    }

    /** A190 · Страна по умолчанию для новой записи: выбранная в плашке админки (у сотрудника с одной страной — она), иначе страна витрины. */
    protected function adminCountry(): ?\App\Models\Country
    {
        return app(\App\Support\AdminScope::class)->selected() ?? country();
    }

    /** Значения по умолчанию для новой записи. */
    public function defaults(Request $request): array
    {
        return [];
    }

    /**
     * A180 · Автозаполнение из справочника: над формой — поиск «Заполнить из справочника», выбор подставляет значения полей.
     * null — у ресурса справочника нет. Формат: ['label', 'placeholder', 'help',
     *   'clears' => [атрибуты, которые очищаются, если у выбранного значения нет],
     *   'items' => [ключ => ['label', 'hint', 'search' => доп. слова для поиска, 'taken' => bool (уже есть в базе), 'values' => [атрибут => значение]]]].
     * Значения — как атрибуты модели (вложенные массивы для полей с точкой: regulator => [short, url]); в вид формы их переводит presetPayload().
     */
    public function presets(?Model $m = null): ?array
    {
        return null;
    }

    /**
     * A182 · Подстановка по значению поля (сайт, название, БИН): кнопка под полем → запрос на сервер → заполняются пустые поля формы.
     * key => ['field' => поле-источник, 'label' => текст кнопки, 'run' => fn (string $value, Request, ?Model) => ['values' => [атрибут => значение], 'message']].
     * Значения — как у presets(): атрибуты модели; ошибка источника — исключение с понятным текстом.
     */
    public function lookups(): array
    {
        return [];
    }

    /** A182 · Ответ подстановки в виде формы: [имя поля ввода => значение] только для полей ресурса. */
    public function lookupPayload(array $values, ?Model $m = null): array
    {
        $out = [];
        foreach ($this->fields($m) as $f) {
            if (($f['virtual'] ?? false) || ($f['type'] ?? '') === 'password' || ! Arr::has($values, $f['name'])) {
                continue;
            }
            $out[self::inputName($f['name'])] = $this->formValue($f, data_get($values, $f['name']));
        }

        return $out;
    }

    /** A180 · Справочник для формы: значения разложены по именам полей ввода (regulator[short]) и приведены к виду формы. */
    public function presetPayload(?Model $m = null): ?array
    {
        $p = $this->presets($m);
        if (! $p || empty($p['items'])) {
            return null;
        }
        $fields = collect($this->fields($m))->reject(fn ($f) => ($f['virtual'] ?? false) || ($f['type'] ?? '') === 'password');
        // 'clears' => [атрибуты]: поля, которые справочник очищает, если у выбранной записи значения нет (лимиты прошлой страны не остаются)
        $clears = (array) ($p['clears'] ?? []);
        $p['items'] = collect($p['items'])->map(function (array $it, $key) use ($fields, $clears) {
            $values = [];
            foreach ($fields as $f) {
                $v = data_get($it['values'], $f['name']);
                if ($v === null && ! Arr::has($it['values'], $f['name'])
                    && ! collect($clears)->contains(fn ($c) => $f['name'] === $c || str_starts_with($f['name'], $c.'.'))) {
                    continue;
                }
                $values[self::inputName($f['name'])] = $this->formValue($f, $v);
            }

            return ['key' => (string) $key, 'label' => $it['label'], 'hint' => $it['hint'] ?? '', 'taken' => (bool) ($it['taken'] ?? false),
                'search' => mb_strtolower($it['label'].' '.$key.' '.($it['search'] ?? '')), 'values' => $values];
        })->values()->all();

        return $p;
    }

    /** A188 · Транслитерация букв для предпросмотра адреса в форме — та же, что у slug() на сервере (русская). */
    public static function slugMap(): array
    {
        static $map;

        return $map ??= collect(preg_split('//u', 'абвгдеёжзийклмнопрстуфхцчшщъыьэюяәғқңөұүһіїєґўі', -1, PREG_SPLIT_NO_EMPTY))
            ->mapWithKeys(fn ($c) => [$c => substr(slug('a'.$c.'a'), 1, -1)])->all();
    }

    /** A180 · Имя поля ввода: regulator.short → regulator[short]. */
    public static function inputName(string $dot): string
    {
        return str_contains($dot, '.') ? preg_replace('/\.([^.]+)/', '[$1]', $dot) : $dot;
    }

    /** Перед сохранением: можно поправить данные / модель. */
    public function saving(Model $m, array $data, Request $request): void {}

    /** A32 · После сохранения (у модели уже есть id): связи многие-ко-многим из виртуальных полей. */
    public function saved(Model $m, array $data, Request $request): void {}

    /** A106 · Кнопки в шапке списка: [['label', 'url', 'icon', 'post' => bool, 'primary' => bool]]. */
    public function headerActions(): array
    {
        return [];
    }

    /** Сводка над списком: [подпись => число]. */
    public function summary(): array
    {
        return [];
    }

    // ── Общая механика ──────────────────────────────────────

    /** A70 · Поиск по колонкам ресурса (список и общий поиск ⌘K). */
    public function applySearch(Builder $q, string $term): Builder
    {
        if ($term !== '') {
            $search = $this->search();
            if ($search instanceof \Closure) {
                $search($q, $term);
            } else {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';
                $q->where(function ($w) use ($search, $like, $term) {
                    foreach ($search as $col) {
                        str_contains($col, '.')
                            ? $w->orWhereHas(Str::beforeLast($col, '.'), fn ($r) => $r->where(Str::afterLast($col, '.'), 'like', $like))
                            : $w->orWhere($col, 'like', $like);
                    }
                    if (ctype_digit($term)) {
                        $w->orWhere($w->getModel()->getQualifiedKeyName(), (int) $term);
                    }
                });
            }
        }

        return $q;
    }

    /** Применить поиск, фильтры и сортировку запроса. */
    public function applyRequest(Builder $q, Request $request): Builder
    {
        $this->applySearch($q, trim((string) $request->query('q')));

        foreach ($this->filters() as $name => $f) {
            $v = $request->query($name);
            if ($v !== null && $v !== '' && (! isset($f['options']) || array_key_exists($v, $this->options($f['options'])))) {
                ($f['apply'])($q, $v);
            }
        }

        [$col, $dir] = $this->sort($request);
        $q->reorder()->orderBy($col, $dir);
        if ($col !== 'id') {
            $q->orderBy($q->getModel()->getQualifiedKeyName(), 'desc');
        }

        return $q;
    }

    /** [колонка, направление] — только из разрешённых колонок. */
    public function sort(Request $request): array
    {
        $allowed = array_filter(array_map(fn ($c) => $c['sort'] ?? null, $this->columns()));
        $col = (string) $request->query('sort');
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        return in_array($col, $allowed, true) ? [$col, $dir] : $this->defaultSort();
    }

    public function options(array|\Closure $options): array
    {
        return $options instanceof \Closure ? $options() : $options;
    }

    /** Правила валидации из полей формы. */
    public function rules(?Model $m): array
    {
        $rules = [];
        foreach ($this->fields($m) as $f) {
            $r = $f['rules'] ?? ['nullable'];
            $type = $f['type'] ?? 'text';
            if ($type === 'select' && isset($f['options']) && ! collect($r)->contains(fn ($x) => is_string($x) && str_starts_with($x, 'in:'))) {
                $r[] = Rule::in(array_map('strval', array_keys($this->options($f['options']))));
            }
            if ($type === 'json') {
                $r[] = 'json';
            }
            if ($type === 'image') { // A54 · путь/URL строкой + загрузка файла рядом
                $rules[$f['name'].'__upload'] = ['nullable', 'file', 'mimes:svg,png,jpg,jpeg,webp,gif', 'max:3072']; // A244 · фото карт тяжелее значков
                $r = array_merge(['nullable', 'string', 'max:255'], array_diff($r, ['nullable']));
            }
            if ($type === 'checks') { // A32
                $r = ['nullable', 'array'];
                $rules[$f['name'].'.*'] = [Rule::in(array_map('strval', array_keys($this->options($f['options']))))];
            }
            $rules[$f['name']] = $r;
        }

        return $rules;
    }

    /** Значение поля для формы (с old()). */
    public function value(?Model $m, array $f, array $defaults = []): mixed
    {
        if (($f['virtual'] ?? false) && $m) { // A32
            return isset($f['value']) ? ($f['value'])($m) : null;
        }
        $v = $m ? data_get($m, $f['name']) : ($defaults[$f['name']] ?? ($f['default'] ?? null));
        if (isset($f['display'])) { // A246 · хранится ключ, в поле — подпись (titanium → «Титан»)
            $v = ($f['display'])($v);
        }

        return $this->formValue($f, $v);
    }

    /** A180 · Значение атрибута → вид поля формы (список строкой, JSON текстом). */
    public function formValue(array $f, mixed $v): mixed
    {
        $v = $v instanceof \BackedEnum ? $v->value : $v;
        $v = $v instanceof \DateTimeInterface ? $v->format(($f['type'] ?? '') === 'datetime' ? 'Y-m-d\TH:i' : 'Y-m-d') : $v; // A37: datetime

        return match ($f['type'] ?? 'text') {
            'list' => is_array($v) ? implode("\n", $v) : $v,
            'json' => $v === null ? '' : (is_string($v) ? $v : json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
            'password' => '',
            'bool' => (bool) $v,
            'checks' => array_map('strval', (array) $v),
            default => is_array($v) ? null : $v,
        };
    }

    /**
     * A54 · Загруженные картинки полей type=image: файл → public/uploads/{ключ ресурса}/, путь — в данные поля.
     * SVG проверяется: без скриптов, обработчиков on*, javascript: и foreignObject (картинку можно открыть по прямой ссылке).
     */
    public function absorbUploads(Request $request, array $data, ?Model $m = null): array
    {
        foreach ($this->fields($m) as $f) {
            if (($f['type'] ?? '') !== 'image') {
                continue;
            }
            if (! ($file = $request->file($f['name'].'__upload'))) {
                // A244 · ссылка на картинку с чужого сайта скачивается к нам (не вышло — остаётся ссылкой)
                $url = data_get($data, $f['name']);
                if (\App\Support\RemoteImage::isExternal($url, $request->getHost())) {
                    $base = Str::afterLast((string) parse_url($url, PHP_URL_PATH), '/');
                    $local = \App\Support\RemoteImage::store($url, 'uploads/'.$this->key(), Str::beforeLast($base, '.') ?: $this->key());
                    if ($local) {
                        data_set($data, $f['name'], $local);
                    }
                }

                continue;
            }
            $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());
            if ($ext === 'svg' && ! self::safeSvg((string) file_get_contents($file->getRealPath()))) {
                throw \Illuminate\Validation\ValidationException::withMessages([$f['name'] => 'В SVG есть скрипт или внешние ссылки — такой файл не принимаем.']);
            }
            $dir = 'uploads/'.$this->key();
            $name = slug(Str::beforeLast($file->getClientOriginalName(), '.')) ?: 'image';
            $name = Str::limit($name, 40, '').'-'.Str::lower(Str::random(6)).'.'.$ext;
            $file->move(public_path($dir), $name);
            $data[$f['name']] = '/'.$dir.'/'.$name;
            unset($data[$f['name'].'__upload']);
        }

        return $data;
    }

    /** A54 · SVG без активного содержимого. */
    public static function safeSvg(string $svg): bool
    {
        return ! preg_match('/<\s*(script|foreignObject|iframe|embed|object)\b|\son[a-z]+\s*=|javascript:|<!ENTITY|(?:xlink:)?href\s*=\s*["\']\s*(?!#|data:image)/i', $svg);
    }

    /** Заполнить модель проверенными данными формы. */
    public function fill(Model $m, array $data): void
    {
        foreach ($this->fields($m) as $f) {
            $name = $f['name'];
            if ($f['virtual'] ?? false) {
                continue; // A32 · пишется в saved()
            }
            if (! array_key_exists($name, $data) && ! in_array($f['type'] ?? '', ['bool', 'checks'], true) && ! str_contains($name, '.')) {
                continue;
            }
            $v = data_get($data, $name);
            $v = match ($f['type'] ?? 'text') {
                'bool' => (bool) $v,
                'list' => $v === null ? null : array_values(array_filter(array_map('trim', preg_split('/[\n,|]+/u', (string) $v)))),
                'json' => $v === null || $v === '' ? null : json_decode($v, true),
                'checks' => array_values(array_filter((array) $v, fn ($x) => $x !== null && $x !== '')) ?: null, // A32
                'password' => $v,
                default => $v === '' ? null : $v,
            };
            if (($f['type'] ?? '') === 'password' && ($v === null || $v === '')) {
                continue;
            }
            if (($f['type'] ?? '') === 'bool' && str_contains($name, '.') === false && ! array_key_exists($name, $data)) {
                $v = false;
            }
            if (str_contains($name, '.')) {
                $attr = Str::before($name, '.');
                $json = (array) ($m->getAttribute($attr) ?? []);
                data_set($json, Str::after($name, '.'), $v === '' ? null : $v);
                $m->setAttribute($attr, self::prune($json) ?: null);
            } else {
                $m->setAttribute($name, $v);
            }
        }
    }

    private static function prune(array $a): array
    {
        foreach ($a as $k => $v) {
            if (is_array($v)) {
                $a[$k] = self::prune($v);
            }
            if ($a[$k] === null || $a[$k] === '' || $a[$k] === []) {
                unset($a[$k]);
            }
        }

        return $a;
    }

    /** Группы полей для формы: группа → поля. */
    public function groups(?Model $m): array
    {
        return collect($this->fields($m))->groupBy(fn ($f) => $f['group'] ?? 'Основное')->map->all()->all();
    }

    // Помощники для колонок
    protected static function html(string $html): HtmlString
    {
        return new HtmlString($html);
    }

    protected static function yesNo(?bool $v): HtmlString
    {
        return new HtmlString($v ? '<span class="chip !text-[var(--ok)]">да</span>' : '<span class="chip faint">нет</span>');
    }
}
