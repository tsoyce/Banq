<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Countries;
use App\Support\Profile\OidcClaims;
use App\Support\Profile\ProfileFields;
use App\Support\Username;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'username', 'email', 'password', 'role', 'avatar', 'city', 'country_code', 'bio', 'is_public', 'notify',
    // A208 · личные данные (имена — claims OIDC) и кто их видит
    'given_name', 'family_name', 'middle_name', 'birthdate', 'gender', 'phone_number', 'website', 'locale', 'zoneinfo', 'privacy'])]
#[Hidden(['password', 'remember_token', 'phone_number', 'birthdate', 'claim_sources'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** A28 · Уведомления на почту и значения по умолчанию. */
    public const NOTIFY = [
        'review_status' => ['Решение модератора', 'Когда отзыв опубликован или отклонён — с причиной', true],
        'review_reply' => ['Ответ банка на отзыв', 'Когда представитель банка ответил вам', true],
        'rate_changes' => ['Ставки в избранном', 'Когда меняется ставка по избранным вкладам', false],
    ];

    /** A28 · Ступени автора в народном рейтинге: [мин. опубликованных отзывов, мин. «полезно», подпись]. */
    public const LEVELS = [
        [10, 50, 'Эксперт'],
        [5, 10, 'Знаток'],
        [2, 0, 'Автор'],
        [1, 0, 'Первый отзыв'],
        [0, 0, 'Читатель'],
    ];

    /** Набор «тип:id» избранного — один запрос на страницу. */
    private ?array $favoriteKeys = null;

    protected static function booted(): void
    {
        // A28 · Каждому — адрес публичного профиля
        static::creating(function (User $user) {
            $user->username ??= Username::generate($user->name ?: 'user');
        });
    }

    /** A18 · Отзывы пользователя о банках. */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** A209 · Внешние учётные записи (вход через TSOY ID и др.). */
    public function identities(): HasMany
    {
        return $this->hasMany(UserIdentity::class);
    }

    /** A28 · Избранное (вклады и банки). */
    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /** A28 · Сохранённые сравнения вкладов. */
    public function comparisons(): HasMany
    {
        return $this->hasMany(SavedComparison::class);
    }

    /** A18 · Редакция: правит сайт и видит неопубликованное. */
    public function isStaff(): bool
    {
        return in_array($this->role, ['admin', 'editor'], true);
    }

    /** A621 · Следит за отзывами и комментариями: редакция и модератор. */
    public function moderates(): bool
    {
        return $this->isStaff() || $this->role === 'moderator';
    }

    /** A621 · Видит черновики на сайте: редакция и тестер. */
    public function previewsDrafts(): bool
    {
        return $this->isStaff() || $this->role === 'tester';
    }

    /** A621 · Открыта ли админка — целиком или частью (App\Support\StaffAccess). */
    public function worksInAdmin(): bool
    {
        return in_array($this->role, \App\Support\StaffAccess::INSIDE, true);
    }

    /** A28 · В избранном ли вклад/банк. */
    public function hasFavorite(Model $model): bool
    {
        $this->favoriteKeys ??= $this->favorites()->get(['favoritable_type', 'favoritable_id'])
            ->map(fn ($f) => $f->favoritable_type.':'.$f->favoritable_id)->flip()->all();

        return isset($this->favoriteKeys[$model->getMorphClass().':'.$model->getKey()]);
    }

    public function forgetFavorites(): void
    {
        $this->favoriteKeys = null;
    }

    /** A28 · Включено ли уведомление (с учётом значений по умолчанию). */
    public function wants(string $key): bool
    {
        return (bool) (($this->notify ?? [])[$key] ?? (self::NOTIFY[$key][2] ?? false));
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar ? asset($this->avatar) : null;
    }

    public function initial(): string
    {
        return mb_strtoupper(mb_substr(trim($this->name) ?: '?', 0, 1));
    }

    /** Оттенок градиента аватара-заглушки — стабильный для пользователя. */
    public function hue(): int
    {
        return (crc32((string) $this->id.$this->username) % 360 + 360) % 360;
    }

    /** «ноября 2026» — родительный падеж для «с …». */
    public function memberSince(): string
    {
        return $this->created_at ? preg_replace('/^\d+\s+/u', '', $this->created_at->locale('ru')->isoFormat('D MMMM YYYY')) : '';
    }

    public function countryName(): ?string
    {
        return Countries::name($this->country_code);
    }

    /** Город и страна; $any — без учёта приватности (A210: на чужих глазах — только если «Город и страна» открыты всем). */
    public function location(bool $any = false): ?string
    {
        if (! $any && ProfileFields::visibility($this, 'location') !== ProfileFields::PUBLIC) {
            return null;
        }

        return collect([$this->city, $this->countryName()])->filter()->join(', ') ?: null;
    }

    /** A208 · «Анна Ким» из given_name + family_name, иначе отображаемое имя. */
    public function fullName(): string
    {
        return collect([$this->given_name, $this->middle_name, $this->family_name])->filter()->join(' ') ?: $this->name;
    }

    /** A211 · Поле пришло от провайдера входа (TSOY ID) — в кабинете только для чтения. */
    public function fromProvider(string $column): ?string
    {
        return OidcClaims::source($this, $column);
    }

    public function profileUrl(): ?string
    {
        return $this->is_public && $this->username ? route('profile.show', $this->username) : null;
    }

    /**
     * A28 · Ступень автора по опубликованным отзывам и «полезно».
     *
     * @return array{label: string, next: ?string, need: ?int}
     */
    public function level(int $reviews, int $helpful): array
    {
        foreach (self::LEVELS as $i => [$minReviews, $minHelpful, $label]) {
            if ($reviews >= $minReviews && $helpful >= $minHelpful) {
                $next = self::LEVELS[$i - 1] ?? null;

                return ['label' => $label, 'next' => $next[2] ?? null, 'need' => $next ? max(0, $next[0] - $reviews) : null];
            }
        }

        return ['label' => 'Читатель', 'next' => null, 'need' => null];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
            'is_public' => 'boolean',
            'notify' => 'array',
            'admin_countries' => 'array', // A46 · страны сотрудника (null — все)
            'birthdate' => 'date', // A208
            'phone_verified_at' => 'datetime',
            'privacy' => 'array',
            'claim_sources' => 'array', // A211 · {колонка: провайдер}
            'claims_synced_at' => 'datetime',
        ];
    }
}
