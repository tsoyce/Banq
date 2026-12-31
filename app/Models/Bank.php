<?php

namespace App\Models;

use App\Enums\BankFeature;
use App\Enums\BankKind;
use App\Support\CurrentCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class Bank extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'deposit_insured' => 'boolean', 'founded_year' => 'integer', 'aliases' => 'array',
        'assets_bn' => 'decimal:1', 'capital_bn' => 'decimal:1', 'financials_at' => 'date', // A18
        'kind' => BankKind::class, 'is_state' => 'boolean', 'features' => 'array', // A200
    ];

    protected static function booted(): void
    {
        static::saving(function (Bank $bank) {
            $bank->code = Str::upper(trim($bank->code));
            $bank->slug ??= slug($bank->short_name ?: $bank->name);
            // A21 · банк без страны попадает в страну по умолчанию (первая из списка)
            $bank->country_id ??= Country::query()->orderBy('sort')->value('id');
            // A200 · новый банк без указанных возможностей получает типичные для своего типа
            $bank->kind ??= BankKind::Universal;
            if (! $bank->exists && $bank->features === null) {
                $bank->features = $bank->kind->typicalFeatures();
            }
        });
    }

    /** A21 · Страна банка: валюта, регулятор, система гарантирования вкладов. */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** A21 · Банки страны (id, модель или null = текущая страна витрины). */
    public function scopeInCountry(Builder $q, Country|int|null $country = null): Builder
    {
        $id = $country instanceof Country ? $country->id : ($country ?? app(CurrentCountry::class)->id());

        return $id ? $q->where('country_id', $id) : $q;
    }

    public function depositProducts(): HasMany
    {
        return $this->hasMany(DepositProduct::class);
    }

    public function depositRates(): HasManyThrough
    {
        return $this->hasManyThrough(DepositRate::class, DepositProduct::class);
    }

    /** A30 · Банковские карты. */
    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    /** A240 · Кредиты банка. */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /** A30 · Пакеты услуг. */
    public function servicePackages(): HasMany
    {
        return $this->hasMany(ServicePackage::class);
    }

    /** A18 · История оценок (авторская, снимки объективной и народной). */
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    /** A18 · Отзывы клиентов (на сайте — только approved). */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** A18 · Код для круглой марки (не длиннее 4 символов). */
    public function mark(): string
    {
        return Str::limit($this->code, 4, '');
    }

    /** A241 · Знак банка: загруженный логотип или буквы кода на фирменном цвете. $class — размеры (!w-14 !h-14 …). */
    public function markHtml(string $class = '', string $attrs = ''): HtmlString
    {
        $c = e($this->brand_color ?: 'var(--brand-1)');
        $extra = trim($class.($this->logo ? ' has-logo' : ''));
        $inner = $this->logo
            ? '<img src="'.e($this->logo).'" alt="" loading="lazy" decoding="async">'
            : e($this->mark());

        return new HtmlString('<span class="bank-mark'.($extra !== '' ? ' '.$extra : '').'" style="--c: '.$c.'"'.($attrs !== '' ? ' '.$attrs : '').' title="'.e($this->displayName()).'">'.$inner.'</span>');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', 'active');
    }

    /** A609 · Банк открыт посетителю: работает, и его страна показывается на сайте. */
    public function isOpen(): bool
    {
        return $this->status === 'active' && $this->country?->is_active !== false;
    }

    /** A609 · Открытые банки любой страны сайта — для поиска и карты сайта (каталоги берут одну страну — inCountry). */
    public function scopeOpen(Builder $q): Builder
    {
        return $q->active()->whereDoesntHave('country', fn ($c) => $c->where('is_active', false));
    }

    /** A200 · Тип организации (не null даже для записей до миграции). */
    public function kindEnum(): BankKind
    {
        return $this->kind instanceof BankKind ? $this->kind : (BankKind::tryFrom((string) $this->kind) ?? BankKind::Universal);
    }

    /** A200 · Возможности банка списком enum. */
    public function featureList(): array
    {
        return BankFeature::list($this->features);
    }

    public function hasFeature(BankFeature|string $f): bool
    {
        return in_array($f instanceof BankFeature ? $f->value : $f, (array) $this->features, true);
    }

    /** A200 · Обычный банк: универсальный или цифровой (не жилищный оператор, не институт развития). */
    public function isRegular(): bool
    {
        return in_array($this->kindEnum(), [BankKind::Universal, BankKind::Digital], true);
    }

    public function displayName(): string
    {
        return $this->short_name ?: $this->name;
    }

    /**
     * Поиск по коду (BCC), имени или алиасу (Halyk, Homecredit…) — для импорта. Без учёта регистра, пробелов и дефисов.
     * A21: $country — искать только среди банков этой страны (null — во всех).
     */
    public static function findByIdentifier(string $value, Country|int|null $country = null): ?self
    {
        $needle = static::normalize($value);
        $countryId = $country instanceof Country ? $country->id : $country;

        return static::query()->when($countryId, fn ($q) => $q->where('country_id', $countryId))->get()->first(fn (Bank $b) => in_array($needle, array_map(
            static::normalize(...),
            array_filter([$b->code, $b->short_name, $b->name, ...($b->aliases ?? [])])
        ), true));
    }

    /** A31 · Нормализация для сопоставления без пунктуации вообще: «Visa Gold» → «visagold», «world_elite» → «worldelite». */
    public static function normalizeKey(string $v): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(trim($v)));
    }

    public static function normalize(string $v): string
    {
        return preg_replace('/[\s\-_.«»"\']+/u', '', mb_strtolower(trim($v)));
    }
}
