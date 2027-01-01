<?php

namespace App\Admin\Resources;

use App\Admin\Resource;
use App\Models\Country;
use App\Models\User;
use App\Support\AdminScope;
use App\Support\Profile\ProfileFields;
use App\Support\StaffAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** A24 · Пользователи и роли (только для admin). Личный кабинет — отдельный модуль профиля. */
class UserResource extends Resource
{
    public const ROLES = StaffAccess::ROLES;

    public function key(): string
    {
        return 'users';
    }

    public function label(): string
    {
        return 'Пользователи';
    }

    public function singular(): string
    {
        return 'пользователя';
    }

    public function model(): string
    {
        return User::class;
    }

    public function icon(): string
    {
        return 'users';
    }

    public function roles(): array
    {
        return ['admin'];
    }

    public function query(): Builder
    {
        return User::query()->withCount(['reviews', 'identities']);
    }

    public function search(): array
    {
        return ['name', 'email', 'username', 'family_name', 'phone_number']; // A215
    }

    public function filters(): array
    {
        return ['role' => ['label' => 'Роль', 'options' => self::ROLES, 'apply' => fn ($q, $v) => $q->where('role', $v)]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Имя', 'sort' => 'name', 'render' => fn (User $u) => self::html('<p class="font-semibold">'.e($u->name).'</p><p class="faint text-xs">'.e(collect([$u->family_name ? $u->fullName() : null, $u->email])->filter()->join(' · ')).($u->identities_count ? ' · TSOY ID' : '').'</p>')],
            ['key' => 'role', 'label' => 'Роль', 'sort' => 'role', 'render' => fn (User $u) => self::html('<span class="chip">'.e(self::ROLES[$u->role] ?? $u->role).'</span>')],
            ['key' => 'countries', 'label' => 'Страны', 'render' => fn (User $u) => self::html($u->admin_countries
                ? Country::query()->whereIn('id', $u->admin_countries)->ordered()->get()->map(fn ($c) => $c->flagImg('', false))->implode(' ')
                : ($u->worksInAdmin() ? '<span class="faint text-xs">все</span>' : ''))], // A46
            ['key' => 'reviews_count', 'label' => 'Отзывов', 'sort' => 'reviews_count', 'class' => 'tabular'],
            ['key' => 'created_at', 'label' => 'С нами с', 'sort' => 'created_at', 'render' => fn (User $u) => $u->created_at?->format('d.m.Y')],
        ];
    }

    public function fields(?Model $model = null): array
    {
        return [
            ['name' => 'name', 'label' => 'Имя', 'rules' => ['required', 'string', 'max:120']],
            ['name' => 'email', 'label' => 'E-mail', 'type' => 'email', 'rules' => ['required', 'email', 'max:191', Rule::unique('users')->ignore($model)]],
            ['name' => 'role', 'label' => 'Роль', 'type' => 'select', 'options' => self::ROLES, 'rules' => ['required'], 'default' => 'user'],
            // A215 · личные данные (claims OIDC); видимость меняет только сам пользователь в кабинете
            ['name' => 'given_name', 'label' => 'Имя (паспортное)', 'group' => 'Личные данные', 'rules' => ['nullable', 'string', 'max:60']],
            ['name' => 'family_name', 'label' => 'Фамилия', 'group' => 'Личные данные', 'rules' => ['nullable', 'string', 'max:60']],
            ['name' => 'middle_name', 'label' => 'Отчество', 'group' => 'Личные данные', 'rules' => ['nullable', 'string', 'max:60']],
            ['name' => 'birthdate', 'label' => 'Дата рождения', 'type' => 'date', 'group' => 'Личные данные', 'rules' => ['nullable', 'date', 'before:today', 'after:1900-01-01']],
            ['name' => 'gender', 'label' => 'Пол', 'type' => 'select', 'options' => ['' => '—'] + ProfileFields::GENDERS, 'group' => 'Личные данные', 'rules' => ['nullable', Rule::in(array_keys(ProfileFields::GENDERS))]],
            ['name' => 'phone_number', 'label' => 'Телефон', 'group' => 'Личные данные', 'rules' => ['nullable', 'string', 'max:32'], 'help' => 'с «+» и кодом страны'],
            ['name' => 'website', 'label' => 'Сайт', 'type' => 'url', 'group' => 'Личные данные', 'rules' => ['nullable', 'url:http,https', 'max:191']],
            // A46 · страны сотрудника: админ/редактор работает только в них (пусто — во всех). Правит только админ без ограничений.
            ...(app(AdminScope::class)->isRestricted() ? [] : [['name' => 'admin_countries', 'label' => 'Страны сотрудника', 'type' => 'checks',
                'options' => fn () => Country::query()->ordered()->pluck('name', 'id')->all(), 'help' => 'ничего не отмечено — все страны; иначе админка покажет только отмеченные']]),
            ['name' => 'password', 'label' => $model ? 'Новый пароль' : 'Пароль', 'type' => 'password', 'rules' => [$model ? 'nullable' : 'required', 'string', 'min:8', 'max:191'], 'help' => $model ? 'пусто — не менять' : null],
        ];
    }

    public function saving(Model $m, array $data, Request $request): void
    {
        // A46 · id стран — числами; пустой список — «все страны»
        if ($m->admin_countries) {
            $m->admin_countries = array_values(array_map('intval', $m->admin_countries));
        }
        // A215 · телефон — к виду E.164; без «+» и кода страны не сохраняем
        if ($m->isDirty('phone_number')) {
            $m->phone_number = ProfileFields::normalizePhone($m->phone_number);
            $m->phone_verified_at = null;
        }
        // пароль хешируется кастом 'hashed' модели User
        // себя нельзя лишить прав админа — иначе можно запереть админку
        if ($m->is($request->user()) && $m->role !== 'admin') {
            $m->role = 'admin';
        }
    }

    public function bulkActions(): array
    {
        $role = fn (string $r) => fn (Collection $m, Request $req) => 'Роль «'.self::ROLES[$r].'»: '.$m->reject(fn ($u) => $u->is($req->user()))->each->update(['role' => $r])->count();

        return [
            'editor' => ['label' => 'Сделать редакторами', 'run' => $role('editor')],
            'moderator' => ['label' => 'Сделать модераторами', 'run' => $role('moderator')],
            'tester' => ['label' => 'Сделать тестерами', 'run' => $role('tester')],
            'user' => ['label' => 'Сделать пользователями', 'run' => $role('user')],
            'delete' => ['label' => 'Удалить', 'danger' => true, 'confirm' => 'Удалить пользователей вместе с их отзывами?',
                'run' => fn (Collection $m, Request $req) => 'Удалено: '.$m->reject(fn ($u) => $u->is($req->user()))->each->delete()->count()],
        ];
    }

    public function summary(): array
    {
        return ['Всего' => User::count(), 'Админы и редакторы' => User::whereIn('role', ['admin', 'editor'])->count(), 'Новых за 30 дней' => User::where('created_at', '>=', now()->subDays(30))->count()];
    }
}
