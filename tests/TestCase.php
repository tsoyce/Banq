<?php

namespace Tests;

use App\Models\User;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Event;

abstract class TestCase extends BaseTestCase
{
    protected string $lock;

    /** @var list<string> A293 · что положили в кеш объектом (см. guardCacheWrites) */
    private array $cacheObjects = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->lock = sys_get_temp_dir().'/banq-installed-'.uniqid().'.json';
        config(['banq.install_lock' => $this->lock]);
        $this->guardCacheWrites();
    }

    /**
     * A556 · Каждый запрос теста — как новый процесс PHP-FPM: scoped-сервисы (Market, CurrentCountry, WidgetData…)
     * не переживают прошлый запрос. Иначе тест видел бы рынок страны из предыдущего запроса, которого на боевом не бывает.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app->forgetScopedInstances();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /** A587 · actingAs — другой человек в другом браузере: отпечаток пароля прошлого в сессии не остаётся. */
    public function be($user, $guard = null)
    {
        $this->app['session']->forget('password_hash_'.($guard ?? config('auth.defaults.guard')));

        return parent::be($user, $guard);
    }

    /**
     * A293 · Кеш Laravel 13 не восстанавливает объекты (cache.serializable_classes = false): модель или коллекция,
     * положенная в файловый кеш, при чтении превращается в __PHP_Incomplete_Class — кеш тихо промахивается
     * на каждом показе (так было с разделами журнала, A275). Каждый тест следит, чтобы в кеш шли только
     * массивы и скаляры; нарушение роняет тест в tearDown с ключом и классом.
     */
    private function guardCacheWrites(): void
    {
        $this->cacheObjects = [];
        Event::listen(KeyWritten::class, function (KeyWritten $e): void {
            if ($class = self::objectIn($e->value)) {
                $this->cacheObjects[] = $e->key.' → '.$class;
            }
        });
    }

    private static function objectIn(mixed $value): ?string
    {
        if (is_object($value)) {
            return $value::class;
        }
        if (is_array($value)) {
            foreach ($value as $v) {
                if ($class = self::objectIn($v)) {
                    return $class;
                }
            }
        }

        return null;
    }

    protected function tearDown(): void
    {
        $objects = $this->cacheObjects;
        $this->cacheObjects = [];
        @unlink($this->lock);
        parent::tearDown();
        $this->assertSame([], $objects, 'В кеш положен объект — при чтении он не восстановится (A293, docs/PERFORMANCE.md)');
    }

    protected function markInstalled(): void
    {
        file_put_contents($this->lock, '{}');
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    /** A617 · Поставить на главную только эти виджеты: [вид, настройки], … (остальные зоны главной — пустые). */
    protected function homeWidgets(array ...$rows): void
    {
        \App\Models\Widget::query()->whereIn('area', ['home_top', 'home_main', 'home_aside', 'home_bottom'])->delete();
        foreach ($rows as $i => [$type, $settings]) {
            \App\Models\Widget::query()->create(['area' => 'home_top', 'type' => $type, 'settings' => $settings, 'sort' => $i, 'is_active' => true]);
        }
        foreach (['home_main', 'home_aside', 'home_bottom'] as $area) {
            \App\Models\Widget::query()->create(['area' => $area, 'type' => 'html', 'settings' => [], 'sort' => 0, 'is_active' => false]);
        }
        app(\App\Widgets\WidgetRegistry::class)->flush();
    }
}
