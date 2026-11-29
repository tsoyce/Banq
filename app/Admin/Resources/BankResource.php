<?php

namespace App\Admin\Resources;

use App\Admin\Resource;
use App\Enums\BankFeature;
use App\Enums\BankKind;
use App\Models\Bank;
use App\Models\Country;
use App\Support\AdminScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** A24 · Банки: справочник с поиском по алиасам, фильтры по стране/статусу, массовая смена статуса. */
class BankResource extends Resource
{
    public const STATUSES = ['active' => 'Работает', 'revoked' => 'Лицензия отозвана', 'merged' => 'Присоединён'];

    public function key(): string
    {
        return 'banks';
    }

    public function label(): string
    {
        return 'Банки';
    }

    public function singular(): string
    {
        return 'банк';
    }

    public function model(): string
    {
        return Bank::class;
    }

    public function icon(): string
    {
        return 'bank';
    }

    public function exchangeEntity(): ?string
    {
        return 'banks';
    }

    /** A46 · Где у записи страна — для фильтра в плашке админки и стран сотрудника. */
    public function countryScope(): ?string
    {
        return 'country_id';
    }

    public function query(): Builder
    {
        return Bank::query()->with('country')->withCount(['depositProducts', 'depositProducts as live_products_count' => fn ($q) => $q->active()->whereHas('currentRates'), 'cards', 'servicePackages', 'loans']); // A240
    }

    public function search(): \Closure
    {
        return fn (Builder $q, string $term) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('short_name', 'like', "%{$term}%")
            ->orWhere('code', 'like', "%{$term}%")->orWhere('aliases', 'like', '%'.trim(json_encode($term, JSON_UNESCAPED_UNICODE), '"').'%')->orWhere('bin', $term));
    }

    public function defaultSort(): array
    {
        return ['sort', 'asc'];
    }

    public function filters(): array
    {
        return [
            'country' => ['label' => 'Страна', 'options' => fn () => app(AdminScope::class)->countryQuery()->pluck('name', 'id')->all(), 'apply' => fn ($q, $v) => $q->where('country_id', $v)],
            'kind' => ['label' => 'Тип', 'options' => BankKind::options(), 'apply' => fn ($q, $v) => $q->where('kind', $v)], // A202
            'feature' => ['label' => 'Умеет', 'options' => BankFeature::options(), 'apply' => fn ($q, $v) => $q->whereJsonContains('features', $v)],
            'status' => ['label' => 'Статус', 'options' => self::STATUSES, 'apply' => fn ($q, $v) => $q->where('status', $v)],
            'insured' => ['label' => 'Гарантия вкладов', 'options' => ['1' => 'Участник', '0' => 'Не участник'], 'apply' => fn ($q, $v) => $q->where('deposit_insured', $v === '1')],
            'data' => ['label' => 'Данные', 'options' => ['empty' => 'Без вкладов', 'norates' => 'Без действующих ставок', 'nofin' => 'Без финансов'], 'apply' => fn ($q, $v) => match ($v) {
                'empty' => $q->doesntHave('depositProducts'),
                'norates' => $q->whereDoesntHave('depositProducts', fn ($p) => $p->whereHas('currentRates')),
                'nofin' => $q->whereNull('assets_bn'),
            }],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Банк', 'sort' => 'name', 'render' => fn (Bank $b) => self::html(
                '<div class="flex items-center gap-3">'.$b->markHtml().'<div><p class="font-semibold">'.e($b->displayName()).'</p><p class="faint text-xs">'.e($b->name).'</p></div></div>')],
            ['key' => 'country', 'label' => 'Страна', 'sort' => 'country_id', 'render' => fn (Bank $b) => self::html(trim(($b->country?->flagImg() ?? '').' '.e($b->country?->code ?? '—')))], // A46
            ['key' => 'code', 'label' => 'Код', 'sort' => 'code', 'class' => 'font-mono text-sm'],
            ['key' => 'products', 'label' => 'Вкладов', 'sort' => 'deposit_products_count', 'render' => fn (Bank $b) => self::html('<span class="tabular">'.$b->live_products_count.'</span><span class="faint"> / '.$b->deposit_products_count.'</span>')],
            ['key' => 'cards', 'label' => 'Карт', 'sort' => 'cards_count', 'render' => fn (Bank $b) => self::html('<span class="tabular">'.$b->cards_count.'</span>')], // A240
            ['key' => 'more', 'label' => 'Пакетов · кредитов', 'render' => fn (Bank $b) => self::html('<span class="tabular">'.$b->service_packages_count.'</span><span class="faint"> · </span><span class="tabular">'.$b->loans_count.'</span>')],
            ['key' => 'deposit_insured', 'label' => 'Гарантия', 'sort' => 'deposit_insured', 'render' => fn (Bank $b) => self::yesNo($b->deposit_insured)],
            ['key' => 'status', 'label' => 'Статус', 'sort' => 'status', 'render' => fn (Bank $b) => self::html('<span class="chip'.($b->status === 'active' ? '' : ' !text-[var(--bad)]').'">'.e(mb_strtolower(self::STATUSES[$b->status] ?? $b->status)).'</span>')],
            ['key' => 'updated_at', 'label' => 'Изменён', 'sort' => 'updated_at', 'render' => fn (Bank $b) => self::html('<span class="faint text-sm">'.$b->updated_at?->format('d.m.Y').'</span>')],
        ];
    }

    public function fields(?Model $model = null): array
    {
        $countryId = request('country_id', $model?->country_id);

        return [
            ['name' => 'country_id', 'label' => 'Страна', 'type' => 'select', 'options' => fn () => app(AdminScope::class)->countryQuery()->get()->mapWithKeys(fn ($c) => [$c->id => trim($c->flag.' '.$c->name)])->all(), 'rules' => ['required', 'integer', 'exists:countries,id']],
            ['name' => 'code', 'label' => 'Код', 'help' => 'ключ для импорта: BCC, FFIN…', 'class' => 'font-mono uppercase', 'rules' => ['required', 'string', 'max:32', Rule::unique('banks')->where('country_id', $countryId)->ignore($model)]],
            ['name' => 'name', 'label' => 'Полное название', 'span' => 2, 'rules' => ['required', 'string', 'max:160']],
            ['name' => 'short_name', 'label' => 'Короткое имя', 'rules' => ['nullable', 'string', 'max:80']],
            ['name' => 'slug', 'slug_from' => ['short_name', 'name'], 'label' => 'Адрес на сайте', 'help' => 'пусто — из имени', 'rules' => ['nullable', 'alpha_dash', 'max:120', Rule::unique('banks')->ignore($model)]],
            ['name' => 'name_kz', 'label' => 'Название на языке страны', 'span' => 2, 'rules' => ['nullable', 'string', 'max:160']],
            ['name' => 'aliases', 'label' => 'Алиасы', 'type' => 'list', 'span' => 2, 'help' => 'по одному в строке; по ним импорт находит банк'],
            ['name' => 'description', 'label' => 'Описание', 'type' => 'textarea', 'span' => 2, 'rules' => ['nullable', 'string', 'max:5000']],

            // A242 · бренд и контакты: знак файлом или с сайта, сайт — первым, от него заполняется остальное
            ['name' => 'website', 'label' => 'Сайт', 'type' => 'url', 'group' => 'Бренд и контакты', 'span' => 2, 'rules' => ['nullable', 'url', 'max:255']],
            ['name' => 'logo', 'label' => 'Логотип', 'type' => 'image', 'round' => true, 'empty' => 'буквы кода', 'group' => 'Бренд и контакты', 'span' => 2,
                'help' => 'квадратный знак, SVG или PNG; ссылка на чужой сайт при сохранении скачивается к нам'],
            ['name' => 'brand_color', 'label' => 'Фирменный цвет', 'type' => 'color', 'group' => 'Бренд и контакты', 'rules' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/']],
            ['name' => 'phone', 'label' => 'Телефон', 'group' => 'Бренд и контакты', 'rules' => ['nullable', 'string', 'max:32']],

            // A202 · тип организации и что в ней можно сделать
            ['name' => 'kind', 'label' => 'Тип организации', 'type' => 'select', 'group' => 'Тип и статус', 'options' => BankKind::options(), 'rules' => ['nullable'], 'default' => BankKind::Universal->value,
                'help' => 'Отбасы банк — жилищный; ДОМ.РФ, БРК — институт развития'],
            ['name' => 'status', 'label' => 'Статус', 'type' => 'select', 'group' => 'Тип и статус', 'options' => self::STATUSES, 'rules' => ['required'], 'default' => 'active'],
            ['name' => 'is_state', 'label' => 'Государственный', 'type' => 'bool', 'group' => 'Тип и статус'],
            ['name' => 'sort', 'label' => 'Порядок', 'type' => 'number', 'group' => 'Тип и статус', 'rules' => ['nullable', 'integer', 'min:0'], 'default' => 500],
            ['name' => 'features', 'label' => 'Что можно сделать', 'type' => 'checks', 'group' => 'Тип и статус', 'options' => BankFeature::options(), 'default' => BankKind::Universal->typicalFeatures(),
                'help' => 'по отметкам банк попадает в фильтры каталога'],

            ['name' => 'legal_name', 'label' => 'Юр. название', 'group' => 'Реквизиты и надёжность', 'span' => 2, 'rules' => ['nullable', 'string', 'max:255']],
            ['name' => 'bin', 'label' => 'Рег. номер (БИН, ОГРН…)', 'group' => 'Реквизиты и надёжность', 'rules' => ['nullable', 'string', 'max:20']],
            ['name' => 'swift', 'label' => 'SWIFT', 'group' => 'Реквизиты и надёжность', 'class' => 'font-mono uppercase', 'rules' => ['nullable', 'string', 'max:11']],
            ['name' => 'license', 'label' => 'Лицензия', 'group' => 'Реквизиты и надёжность', 'rules' => ['nullable', 'string', 'max:255']],
            ['name' => 'founded_year', 'label' => 'Год основания', 'type' => 'number', 'group' => 'Реквизиты и надёжность', 'rules' => ['nullable', 'integer', 'min:1700', 'max:2100']],
            ['name' => 'deposit_insured', 'label' => 'Участник системы гарантирования вкладов', 'type' => 'bool', 'group' => 'Реквизиты и надёжность', 'default' => true],
            ['name' => 'assets_bn', 'label' => 'Активы, млрд', 'type' => 'decimal', 'group' => 'Реквизиты и надёжность', 'rules' => ['nullable', 'numeric', 'min:0']],
            ['name' => 'capital_bn', 'label' => 'Капитал, млрд', 'type' => 'decimal', 'group' => 'Реквизиты и надёжность', 'rules' => ['nullable', 'numeric', 'min:0']],
            ['name' => 'financials_at', 'label' => 'Финансы на дату', 'type' => 'date', 'group' => 'Реквизиты и надёжность', 'rules' => ['nullable', 'date']],
        ];
    }

    /**
     * A203 · Справочник: тип организации с типичными возможностями и известные «особые» организации разных стран
     * (Отбасы банк, Банк ДОМ.РФ, БРК, ВЭБ.РФ, исламские банки). Страна подставляется, только если она есть в базе.
     */
    public function presets(?Model $m = null): ?array
    {
        $items = [];
        foreach (BankKind::cases() as $k) {
            $items['kind-'.$k->value] = ['label' => $k->label(), 'hint' => 'тип · '.$k->hint(), 'search' => $k->short(),
                'values' => ['kind' => $k->value, 'features' => $k->typicalFeatures(), 'is_state' => in_array($k, [BankKind::Housing, BankKind::Development], true)]];
        }
        $countries = Country::query()->pluck('id', 'code');
        $taken = Bank::query()->get(['country_id', 'code'])->map(fn ($b) => $b->country_id.'/'.$b->code)->flip();
        foreach (self::SPECIAL as $key => $org) {
            if (! $cid = $countries[$org['country']] ?? null) {
                continue;
            }
            $values = ['country_id' => $cid, 'features' => $org['features'] ?? BankKind::from($org['kind'])->typicalFeatures()] + array_diff_key($org, ['country' => 1, 'features' => 1, 'hint' => 1]);
            $items[$key] = ['label' => $org['name'], 'hint' => $org['country'].' · '.BankKind::from($org['kind'])->label().' · '.$org['hint'], 'search' => $org['short_name'].' '.$org['code'],
                'taken' => ($m?->country_id.'/'.$m?->code) !== $cid.'/'.$org['code'] && $taken->has($cid.'/'.$org['code']), 'values' => $values];
        }

        return [
            'label' => 'Тип организации или известная организация',
            'placeholder' => 'Жилищный, институт развития, Отбасы, ДОМ.РФ…',
            'help' => 'Тип подставит типичные возможности; организация — ещё и название, код и сайт.',
            'items' => $items,
        ];
    }

    /** A203 · Известные небанальные финансовые организации. */
    public const SPECIAL = [
        'otbasy' => ['country' => 'KZ', 'code' => 'OTBASY', 'name' => 'АО «Отбасы банк»', 'short_name' => 'Отбасы банк', 'kind' => 'housing', 'is_state' => true, 'website' => 'https://hcsbk.kz',
            'features' => ['deposits', 'loans', 'mortgage'], 'hint' => 'жилстройсбережения и ипотека, без карт и зарплатных проектов'],
        'dbk' => ['country' => 'KZ', 'code' => 'DBK', 'name' => 'АО «Банк Развития Казахстана»', 'short_name' => 'БРК', 'kind' => 'development', 'is_state' => true, 'website' => 'https://www.kdb.kz',
            'features' => ['loans', 'business'], 'hint' => 'финансирует крупные проекты, вкладов для людей нет'],
        'alhilal' => ['country' => 'KZ', 'code' => 'ALHILAL', 'name' => 'АО «Исламский Банк Al Hilal»', 'short_name' => 'Al Hilal', 'kind' => 'islamic', 'is_state' => false, 'website' => 'https://alhilal.kz',
            'hint' => 'исламский банк'],
        'zaman' => ['country' => 'KZ', 'code' => 'ZAMAN', 'name' => 'АО «Исламский банк Заман-Банк»', 'short_name' => 'Заман-Банк', 'kind' => 'islamic', 'is_state' => false, 'website' => 'https://zaman.kz',
            'hint' => 'исламский банк'],
        'domrf' => ['country' => 'RU', 'code' => 'DOMRF', 'name' => 'АО «Банк ДОМ.РФ»', 'short_name' => 'Банк ДОМ.РФ', 'kind' => 'development', 'is_state' => true, 'website' => 'https://domrfbank.ru',
            'features' => ['accounts', 'cards', 'salary', 'deposits', 'loans', 'mortgage', 'transfers', 'business'], 'hint' => 'институт развития, но со счетами, картами и зарплатой'],
        'veb' => ['country' => 'RU', 'code' => 'VEB', 'name' => 'ВЭБ.РФ', 'short_name' => 'ВЭБ.РФ', 'kind' => 'development', 'is_state' => true, 'website' => 'https://veb.ru',
            'features' => ['loans', 'business'], 'hint' => 'госкорпорация развития, для людей продуктов нет'],
    ];

    /**
     * A183 · Кнопки под полями: данные банка с его сайта, из Wikidata по названию и по рег. номеру — заполняют пустые поля.
     * A243 · рег. номер ищется в GLEIF (мировой реестр LEI, любая страна): stat.gov.kz закрыл открытый поиск по БИН.
     */
    public function lookups(): array
    {
        $bank = fn () => app(\App\Services\Autofill\BankLookup::class);
        $country = fn (Request $r) => \App\Models\Country::query()->whereKey($r->input('country_id'))->value('code');

        return [
            'site' => ['field' => 'website', 'label' => 'Заполнить с сайта банка', 'run' => fn (string $v) => $bank()->bySite($v)],
            'wiki' => ['field' => 'name', 'label' => 'Найти в Wikidata', 'run' => fn (string $v, Request $r) => $bank()->byWikidata($v, $r->input('website'))],
            'bin' => ['field' => 'bin', 'label' => 'Найти по номеру (GLEIF)', 'run' => fn (string $v, Request $r) => $bank()->byRegistry($v, $country($r))],
        ];
    }

    public function defaults(Request $request): array
    {
        return ['country_id' => $this->adminCountry()?->id]; // A190 · страна из плашки админки
    }

    public function saving(Model $m, array $data, Request $request): void
    {
        if (! $m->slug) {
            $m->slug = null; // соберётся из имени в Bank::booted
        }
    }

    public function bulkActions(): array
    {
        $status = fn (string $s) => fn (Collection $m) => 'Статус «'.mb_strtolower(self::STATUSES[$s]).'»: '.$m->each->update(['status' => $s])->count();

        return [
            'active' => ['label' => 'Статус: работает', 'run' => $status('active')],
            'revoked' => ['label' => 'Статус: лицензия отозвана', 'run' => $status('revoked')],
            'insured' => ['label' => 'Отметить участниками гарантии', 'run' => fn (Collection $m) => 'Отмечено: '.$m->each->update(['deposit_insured' => true])->count()],
            ...parent::bulkActions(),
        ];
    }

    public function title(Model $m): string
    {
        return $m->displayName();
    }

    public function publicUrl(Model $m): ?string
    {
        return $m->status === 'active' ? route('banks.show', $m) : null;
    }

    public function editAside(Model $m): ?string
    {
        return view('admin.resource.aside-bank', ['bank' => $m])->render();
    }

    public function summary(): array
    {
        return ['Всего' => Bank::count(), 'Работают' => Bank::active()->count(), 'Без ставок' => Bank::whereDoesntHave('depositProducts', fn ($p) => $p->whereHas('currentRates'))->count()];
    }
}
