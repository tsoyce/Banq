<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Database\Backup;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

/** A588 · Копия базы: восстанавливается целиком (и на SQLite, и на MariaDB), старые удаляются, скачивает только администратор. */
class BackupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        // не RefreshDatabase: копия читает базу своим подключением и незакрытой транзакции теста не видит
        $this->artisan('migrate:fresh');
        $this->withoutVite();
        $this->markInstalled();
        $this->dir = sys_get_temp_dir().'/banq-backup-'.uniqid();
        config(['banq.backup.dir' => $this->dir.'/copies']);
        File::ensureDirectoryExists($this->dir.'/public/uploads/posts');
        $this->app->usePublicPath($this->dir.'/public');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        RefreshDatabaseState::$migrated = false; // следующий тест начнёт с чистой базы
        parent::tearDown();
    }

    public function test_copy_restores_to_the_same_data(): void
    {
        $nasty = "Кавычка ' \" обратная \\ перевод\nстроки ; -- 😀 %s";
        User::factory()->create(['name' => $nasty, 'bio' => null, 'email' => 'copy@example.com']);
        User::factory()->count(3)->create();
        $file = app(Backup::class)->run()['db']['file'];
        $sql = gzdecode(File::get($this->dir.'/copies/'.$file));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->dir.'/copies/'.$file)), -4));

        $mysql = DB::getDriverName() !== 'sqlite';
        if ($mysql) {
            $c = DB::getConfig();
            $name = $c['database'].'_restore';
            DB::statement("DROP DATABASE IF EXISTS `{$name}`");
            DB::statement("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$name};charset=utf8mb4", $c['username'], $c['password']);
            $st = $pdo->query($sql);
            while ($st->nextRowset()) {
                // ошибка любой команды — исключение
            }
        } else {
            $pdo = new PDO('sqlite::memory:');
            $pdo->exec($sql);
        }

        $tables = collect(\Illuminate\Support\Facades\Schema::getTables())->when($mysql, fn ($t) => $t->where('schema', DB::getDatabaseName()))->pluck('name');
        $this->assertGreaterThan(40, $tables->count());
        foreach ($tables as $t) {
            $q = $mysql ? "`{$t}`" : "\"{$t}\"";
            $this->assertEquals(DB::getPdo()->query("SELECT * FROM {$q}")->fetchAll(PDO::FETCH_ASSOC), $pdo->query("SELECT * FROM {$q}")->fetchAll(PDO::FETCH_ASSOC), $t);
        }
        $this->assertSame($nasty, $pdo->query("SELECT name FROM users WHERE email = 'copy@example.com'")->fetchColumn());
        if ($mysql) {
            DB::statement('DROP DATABASE `'.DB::getDatabaseName().'_restore`');
        }
    }

    public function test_broken_copy_is_reported(): void
    {
        $file = app(Backup::class)->run()['db']['file'];
        $path = $this->dir.'/copies/'.$file;
        $this->artisan('banq:backup', ['--check' => $file])->expectsOutputToContain('Копия цела')->assertSuccessful();
        File::put($path, gzencode(substr((string) gzdecode(File::get($path)), 0, -80)));
        $this->expectExceptionMessage('оборвана');
        app(Backup::class)->verify($file);
    }

    public function test_old_copies_are_removed_but_the_last_one_stays(): void
    {
        $this->travelTo('2026-12-23 02:40:00'); // среда
        File::ensureDirectoryExists($this->dir.'/copies');
        foreach (range(1, 80) as $d) {
            File::put($this->dir.'/copies/db-'.now()->subDays($d)->format('Ymd-His').'.sql.gz', 'x');
        }
        app(Backup::class)->run();
        $days = collect(app(Backup::class)->all())->map(fn ($b) => substr($b['file'], 3, 8));
        $this->assertContains('20261210', $days);      // 13 дней назад — ежедневная
        $this->assertNotContains('20261207', $days);   // понедельник, 16 дней назад
        $this->assertContains('20261206', $days);      // воскресенье
        $this->assertNotContains('20261025', $days);   // воскресенье, больше 8 недель назад
        $this->assertCount(1 + 13 + 6, $days);

        $this->travelTo('2027-12-23 02:40:00');
        File::delete(collect(app(Backup::class)->all())->slice(1)->map(fn ($b) => $this->dir.'/copies/'.$b['file'])->all());
        $this->assertCount(1, app(Backup::class)->all());
    }

    public function test_pictures_are_copied_once_and_kept_after_deletion(): void
    {
        $pic = $this->dir.'/public/uploads/posts/a.jpg';
        File::put($pic, 'one');
        $b = app(Backup::class);
        $this->assertSame(['added' => 1, 'total' => 1], $b->run()['files']);
        $this->travel(1)->minutes();
        $this->assertSame(['added' => 0, 'total' => 1], $b->run()['files']);

        File::delete($pic);
        $this->travel(1)->minutes();
        $b->run();
        $copy = $this->dir.'/copies/files/posts/a.jpg';
        $this->assertFileExists($copy);
        $this->travel(59)->days();
        $b->run();
        $this->assertFileExists($copy);
        $this->travel(2)->days();
        $b->run();
        $this->assertFileDoesNotExist($copy);
    }

    public function test_only_admin_makes_and_downloads_copies(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/database/backup')->assertSessionHasNoErrors()->assertRedirect();
        $file = app(Backup::class)->all()[0]['file'];
        $this->get('/admin/database')->assertOk()->assertSee('Сделать сейчас')->assertSee('/admin/database/backup/'.$file);
        $this->get('/admin/database/backup/'.$file)->assertOk()->assertDownload('tsoy-in-'.$file);
        $this->get('/admin/database/backup/..%2F..%2F.env')->assertNotFound();
        $this->get('/admin/database/backup/db-20200101-000000.sql.gz')->assertNotFound();

        $this->actingAs(User::factory()->create(['role' => 'editor']));
        $this->get('/admin/database/backup/'.$file)->assertForbidden();
        $this->post('/admin/database/backup')->assertForbidden();
    }
}
