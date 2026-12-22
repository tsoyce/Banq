<?php

use App\Services\Ratings\RatingBoard;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A18 · Ежедневный снимок объективного и народного рейтинга (история для ▲▼). Cron: php artisan schedule:run
Artisan::command('banq:ratings-snapshot', function (RatingBoard $board) {
    $this->info('Снимок рейтингов: '.$board->snapshot().' записей за '.today()->toDateString());
})->purpose('Сохранить сегодняшний объективный и народный рейтинг банков');

Schedule::command('banq:ratings-snapshot')->dailyAt('03:10');

// A150 · Пульс планировщика: пока cron жив, сборы не запускаются из запросов посетителей (App\Support\SchedulerPulse)
Schedule::call(fn () => App\Support\SchedulerPulse::beat())->name('banq:pulse')->everyMinute();

// A40 · Официальные курсы валют центробанков (НБРК для KZ). Без cron курс всё равно обновится при первом заходе за день.
Artisan::command('banq:fx-sync {--country= : код страны (KZ); по умолчанию все активные с источником} {--days=0 : догрузить историю за N дней} {--date= : дата Y-m-d}', function (App\Services\Currency\CurrencyRates $fx) {
    $countries = App\Models\Country::query()->active()->get()
        ->filter(fn ($c) => $fx->provider($c) && (! $this->option('country') || $c->code === strtoupper($this->option('country'))));
    if ($countries->isEmpty()) {
        $this->warn('Нет стран с источником курсов');

        return 1;
    }
    $code = 0;
    foreach ($countries as $c) {
        try {
            if ((int) $this->option('days') > 0) {
                $this->info($c->code.': загружено дат — '.$fx->backfill($c, (int) $this->option('days')));
            } else {
                $n = $fx->sync($c, $this->option('date') ? Illuminate\Support\Carbon::parse($this->option('date')) : null);
                $this->info($c->code.': '.$n.' курсов на '.$fx->latestDate($c)?->toDateString().' ('.$fx->provider($c)->short().')');
            }
        } catch (Throwable $e) {
            $this->error($c->code.': '.$e->getMessage());
            $code = 1;
        }
    }

    return $code;
})->purpose('Загрузить официальные курсы валют центробанков');

Schedule::command('banq:fx-sync')->hourlyAt(7)->withoutOverlapping();

// A310 · Ключевая ставка и инфляция с сайтов центробанков (ЦБ РФ, НБРК); у остальных стран — ручной ввод в админке
Artisan::command('banq:macro-sync {--country= : код страны (RU); по умолчанию все активные с источником}', function (App\Services\Macro\MacroIndicators $macro) {
    $countries = App\Models\Country::query()->active()->get()
        ->filter(fn ($c) => $macro->provider($c) && (! $this->option('country') || $c->code === strtoupper($this->option('country'))));
    if ($countries->isEmpty()) {
        $this->warn('Нет стран с источником ставки и инфляции');

        return 1;
    }
    $code = 0;
    foreach ($countries as $c) {
        try {
            $this->info($c->code.': новых значений — '.$macro->sync($c).' ('.$macro->provider($c)->short().')');
        } catch (Throwable $e) {
            $this->error($c->code.': '.$e->getMessage());
            $code = 1;
        }
    }

    return $code;
})->purpose('Загрузить ключевую ставку и инфляцию с сайтов центробанков');

Schedule::command('banq:macro-sync')->cron('17 6,15,19 * * *')->withoutOverlapping();

// A55 · Счётчики подписчиков соцсетей (YouTube, Telegram, VK, GitHub) — App\Services\Social\SocialStats
Artisan::command('banq:social-refresh', function (App\Services\Social\SocialStats $social) {
    foreach ($social->refresh() as $network => $r) {
        $r['error'] ? $this->warn($network.': '.$r['error']) : $this->info($network.': '.($r['count'] ?? 'нет ключа — ручное число'));
    }
})->purpose('Обновить счётчики подписчиков соцсетей автора');
Schedule::command('banq:social-refresh')->dailyAt('04:20')->withoutOverlapping();

// A100 · Новости рынка: собрать «созревшие» источники (интервал каждого — в админке), --source=id, --force — все сразу без условных запросов
Artisan::command('banq:news-fetch {--source= : id источника} {--force : не ждать интервала, без ETag} {--prune : удалить старые отклонённые и непроверенные}', function (App\Services\News\NewsCollector $news) {
    if ($this->option('prune')) {
        $this->info('Удалено старых: '.$news->prune());
    }
    $sources = $this->option('source')
        ? App\Models\NewsSource::query()->whereKey((int) $this->option('source'))->get()->mapWithKeys(fn ($s) => [$s->id => $news->run($s, (bool) $this->option('force'))])->all()
        : $news->runDue(null, (bool) $this->option('force'));
    if (! $sources) {
        $this->line('Нет источников, которым пора обновиться');
    }
    foreach ($sources as $id => $r) {
        $name = App\Models\NewsSource::find($id)?->name;
        $r['error'] ? $this->warn("{$name}: {$r['status']} — {$r['error']}")
            : $this->info("{$name}: новых {$r['new']}, уже были {$r['seen']}, отфильтровано {$r['filtered']}, старых {$r['old']}, повторов {$r['duplicates']}".($r['status'] === 'not_modified' ? ' (не менялась)' : ''));
    }
})->purpose('Собрать новости рынка из источников (RSS/Atom/JSON Feed/HTML)');
// A230 · Пересмотреть собранное без решения модератора по правилам темы и спорности
Artisan::command('banq:news-retriage', function (App\Services\News\NewsTriage $t) {
    $r = $t->retriage();
    $this->info("На сайт: {$r['published']}, на проверку: {$r['review']}, не по теме: {$r['rejected']}");
})->purpose('Пересмотреть новости рынка по теме и спорности');

Schedule::command('banq:news-fetch')->everyTenMinutes()->withoutOverlapping();
Schedule::command('banq:news-fetch --prune')->dailyAt('04:40');

// A103 · Сбор данных продуктов → очередь «Сбор данных» в админке (применяется только после проверки)
Artisan::command('banq:harvest {--source= : id источника} {--file= : пакет обмена (путь) — поставить в очередь проверки} {--title= : подпись для --file} {--country= : страна по умолчанию}', function (App\Services\Harvest\HarvestManager $h) {
    if ($file = $this->option('file')) {
        if (! is_file($file)) {
            $this->error('Нет файла '.$file);

            return 1;
        }
        [$bundle, $meta] = $h->parseWithMeta(file_get_contents($file), basename($file));
        $harvest = $h->queue($bundle, $this->option('title') ?: basename($file), $this->option('country'), $meta['sources'], null, $meta['note']);
        $harvest ? $this->info("В очереди #{$harvest->id}: изменений {$harvest->changes()} — проверьте в админке → Данные → Сбор данных")
            : $this->line('Изменений нет — каталог уже совпадает с пакетом');

        return 0;
    }
    $runs = $this->option('source')
        ? App\Models\HarvestSource::query()->whereKey((int) $this->option('source'))->get()->mapWithKeys(fn ($s) => [$s->id => $h->run($s)])->all()
        : $h->runDue();
    foreach ($runs as $id => $r) {
        $name = App\Models\HarvestSource::find($id)?->name;
        $r['error'] ? $this->warn("{$name}: {$r['status']} — {$r['error']}")
            : $this->info("{$name}: ".($r['harvest'] ? "в очереди #{$r['harvest']->id}, изменений {$r['harvest']->changes()}" : 'изменений нет'));
    }
    if (! $runs) {
        $this->line('Нет источников, которым пора');
    }

    return 0;
})->purpose('Собрать данные продуктов банков в очередь проверки');
Schedule::command('banq:harvest')->dailyAt('05:15')->withoutOverlapping();

// A285 · Превью видео YouTube для статей — копия на своём сервере (посетитель не ходит на YouTube до нажатия)
Artisan::command('banq:youtube-thumbs', function () {
    $n = 0;
    App\Models\Post::withoutGlobalScopes()->where('body', 'like', '%data-embed="youtube"%')->each(function ($p) use (&$n) {
        $n += App\Support\Blog\YoutubeThumbs::fetchFor($p, 10);
    });
    $this->info('Скачано превью: '.$n);
})->purpose('Скачать недостающие превью видео YouTube из статей');

Schedule::command('banq:youtube-thumbs')->hourly()->withoutOverlapping();

// A566 · WebP-копии своих картинок (App\Support\Media\ImageVariants): новые и изменённые — каждые 5 минут, не дольше
// 50 секунд за проход; большой первый проход доделывается за несколько запусков. Веб-запрос загрузки не ждёт конвертации.
Artisan::command('banq:images {--budget=50 : секунд на проход} {--purge : удалить все копии}', function (App\Support\Media\ImageVariants $images) {
    if ($this->option('purge')) {
        $images->purge();
        $this->info('Копии удалены, сайт отдаёт оригиналы');

        return;
    }
    if (! settings('images.webp', true)) {
        $this->info('WebP выключен в «Сайт → Картинки»');

        return;
    }
    ini_set('memory_limit', '512M');
    $r = $images->run((int) settings('images.quality', 80), (float) $this->option('budget'));
    $this->info("Готово: {$r['done']}, удалено копий: {$r['removed']}, в очереди: {$r['pending']}, всего картинок: {$r['total']}, {$r['seconds']} с");
    foreach ($r['failed'] as $rel => $why) {
        $this->warn("Пропущено {$rel}: {$why}");
    }
})->purpose('Сделать WebP-копии картинок из public/uploads и public/images');

Schedule::command('banq:images')->everyFiveMinutes()->withoutOverlapping(10);

// A595 · Свои копии картинок с чужих сайтов (App\Support\Media\RemoteCopies): через 5 минут после сбора новостей
Artisan::command('banq:images-remote {--budget=40 : секунд на проход}', function (App\Support\Media\RemoteCopies $copies) {
    ini_set('memory_limit', '512M');
    $r = $copies->run((float) $this->option('budget'));
    $this->info("Скопировано: {$r['added']}, не вышло: {$r['failed']}, удалено ненужных: {$r['removed']}, в очереди: {$r['pending']}, всего копий: {$r['total']}");
})->purpose('Сделать свои копии картинок с чужих сайтов');

Schedule::command('banq:images-remote')->cron('5-59/10 * * * *')->withoutOverlapping(10);

// A584 · Файловый кеш Laravel просроченные записи не удаляет — только перезаписывает. Удаляем раз в час.
Artisan::command('banq:cache-prune', function (App\Support\CachePruner $pruner) {
    $r = $pruner->prune();
    $this->info("Удалено просроченных: {$r['removed']} (".round($r['freed'] / 1048576, 1)." МБ), осталось файлов: {$r['kept']} (".round($r['size'] / 1048576, 1).' МБ)');
})->purpose('Удалить просроченные файлы кеша');

Schedule::command('banq:cache-prune')->hourlyAt(23)->withoutOverlapping();

// A588 · Копия базы и загруженных картинок каждую ночь (App\Services\Database\Backup), «Сайт → База данных» → «Копии»
Artisan::command('banq:backup {--check= : только проверить готовую копию базы (имя файла)}', function (App\Services\Database\Backup $backup) {
    if ($file = $this->option('check')) {
        $r = $backup->verify($file);
        $this->info("Копия цела: таблиц {$r['tables']}, строк {$r['rows']}");

        return 0;
    }
    $r = $backup->run();
    $this->info("База: {$r['db']['file']} (таблиц {$r['db']['tables']}, строк {$r['db']['rows']}); картинок добавлено: {$r['files']['added']}, всего {$r['files']['total']}; удалено старых копий: {$r['removed']}");

    return 0;
})->purpose('Сделать копию базы и загруженных картинок');

Schedule::command('banq:backup')->dailyAt('02:40')->withoutOverlapping();

// A373 · «Ставки в избранном»: письмо тем, у кого вклад в избранном и включено уведомление. Отметка — с прошлой проверки;
// первый запуск только ставит отметку, чтобы не разослать всю историю.
// A589: сбой одного адреса не мешает остальным — App\Services\Deposits\RateAlerts.
Artisan::command('banq:rate-alerts', function (App\Services\Deposits\RateAlerts $alerts) {
    $r = $alerts->run();
    if ($r === null) {
        $this->info('Отметка поставлена, письма — со следующего запуска');

        return;
    }
    $this->info("Изменений ставок: {$r['changes']}, писем: {$r['sent']}".($r['failed'] ? ", не ушло: {$r['failed']} (повторим завтра)" : ''));
})->purpose('Письма об изменении ставок по избранным вкладам');
Schedule::command('banq:rate-alerts')->dailyAt('06:30')->withoutOverlapping();
