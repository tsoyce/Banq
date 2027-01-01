<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * A621 · Кто что делает в админке — одно место для меню, поиска, обзора и проверки доступа.
 *
 * Администратор и редактор — как прежде: пункт решает сам, кому он открыт (Resource::roles(), 'roles' в Navigation).
 * Модератор — только отзывы и комментарии. Тестер видит то же, что редактор, но ничего не меняет,
 * и не видит ключей и выгрузок. Новый раздел для модератора закрыт, пока его не внесут сюда.
 */
class StaffAccess
{
    public const ROLES = ['admin' => 'Администратор', 'editor' => 'Редактор', 'moderator' => 'Модератор', 'tester' => 'Тестер', 'user' => 'Пользователь'];

    /** Кому вообще открыта админка. */
    public const INSIDE = ['admin', 'editor', 'moderator', 'tester'];

    private const MODERATOR_ITEMS = ['admin.reviews.*'];

    /** Открыто модератору, но пунктом меню не стоит: страна в плашке, поиск по своим разделам, что нового. */
    private const MODERATOR_ROUTES = ['admin.reviews.*', 'admin.country', 'admin.search', 'admin.changelog'];

    private const MODERATOR_RESOURCES = ['comments'];

    /** Чего тестеру не видно даже на просмотр: ключи API и выгрузки. */
    private const TESTER_HIDDEN = ['admin.exchange.tokens', 'admin.exchange.tokens.*', 'admin.exchange.export'];

    /** Единственное, что тестер «меняет», — фильтр страны в своей же сессии. */
    private const TESTER_WRITES = ['admin.country'];

    /** Виден ли пункт меню или ресурс. $roles — кому он открыт по своему описанию, $target — имя маршрута или ключ ресурса. */
    public static function sees(?string $role, array $roles, string $target): bool
    {
        return match ($role) {
            'moderator' => in_array($target, self::MODERATOR_RESOURCES, true) || self::in($target, self::MODERATOR_ITEMS),
            'tester' => in_array('editor', $roles, true) && ! self::in($target, self::TESTER_HIDDEN),
            null => false,
            default => in_array($role, $roles, true),
        };
    }

    /** Пускать ли запрос: маршрут, метод и ресурс из адреса. Дальше разделы проверяют сами, как и раньше. */
    public static function allows(?string $role, string $route, bool $reading, ?string $resource = null): bool
    {
        return match ($role) {
            'admin', 'editor' => true,
            'moderator' => $resource !== null ? in_array($resource, self::MODERATOR_RESOURCES, true) : self::in($route, self::MODERATOR_ROUTES),
            'tester' => str_starts_with($route, 'admin.') && ($reading ? ! self::in($route, self::TESTER_HIDDEN) : self::in($route, self::TESTER_WRITES)),
            default => false,
        };
    }

    /** С чего человек начинает в админке: у модератора обзора нет — сразу очередь отзывов. */
    public static function home(User $user): string
    {
        return route($user->role === 'moderator' ? 'admin.reviews.index' : 'admin.dashboard');
    }

    private static function in(string $name, array $patterns): bool
    {
        return Str::is($patterns, $name);
    }
}
