<?php

// A02 · Карта маршрутов. Полный список — docs/REGISTRY.md §Маршруты.

use App\Admin\ResourceRegistry;
use App\Http\Controllers\Account;
use App\Http\Controllers\AdController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\AuthorController;
use App\Http\Controllers\AuthorRatingController;
use App\Http\Controllers\BankController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\ChangelogController;
use App\Http\Controllers\CompareController;
use App\Http\Controllers\ComparisonController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Install\InstallController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PaymentSystemController;
use App\Http\Controllers\PerkController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RatingController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ServicePackageController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\EnsureAdmin;
use App\Services\Compare\CompareRegistry;
use App\Services\Reviews\ReviewTargets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Мастер установки (доступен только до установки — см. EnsureInstalled)
Route::prefix('install')->name('install.')->controller(InstallController::class)->group(function () {
    Route::get('/', 'welcome')->name('welcome');
    Route::get('/database', 'database')->name('database');
    Route::post('/database/test', 'testDatabase')->name('database.test');
    Route::post('/database', 'saveDatabase')->name('database.save');
    Route::get('/site', 'site')->name('site');
    Route::post('/site', 'finish')->name('finish');
});

// Витрина
Route::get('/', HomeController::class)->name('home');

// A14 · Вклады: каталог, сравнение, карточка (compare — до {product}, иначе слово съест маршрут карточки)
Route::prefix('deposits')->name('deposits.')->controller(DepositController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/compare', 'compare')->name('compare');
    Route::get('/{product:slug}', 'show')->name('show');
});

// A33 · Карты, платёжные системы, пакеты услуг (compare — до {card})
Route::prefix('cards')->name('cards.')->controller(CardController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/compare', 'compare')->name('compare');
    Route::get('/{card:slug}', 'show')->name('show');
});
// A84 · Кредиты: каталог с калькулятором и страница кредита; сравнение — общее /compare/loans
Route::get('/loans', [LoanController::class, 'index'])->name('loans.index');
Route::get('/loans/{loan:slug}', [LoanController::class, 'show'])->name('loans.show');
// A53 · Универсальное сравнение: раздел со всеми видами продуктов и таблица одного вида (вклады и карты — на своих страницах)
Route::get('/compare', [CompareController::class, 'index'])->name('compare.index');
Route::get('/compare/{type}', [CompareController::class, 'show'])->where('type', implode('|', array_map(fn ($k) => preg_quote($k, '/'), array_keys(CompareRegistry::TYPES))))->name('compare.show');
Route::get('/compare/{type}/pick', [CompareController::class, 'pick'])->where('type', implode('|', array_map(fn ($k) => preg_quote($k, '/'), array_keys(CompareRegistry::TYPES))))->middleware('throttle:120,1')->name('compare.pick'); // A441
Route::get('/payment-systems', [PaymentSystemController::class, 'index'])->name('payment-systems.index');
Route::get('/payment-systems/{system:slug}', [PaymentSystemController::class, 'show'])->name('payment-systems.show');
Route::get('/packages', [ServicePackageController::class, 'index'])->name('packages.index');
Route::get('/packages/{package:slug}', [ServicePackageController::class, 'show'])->name('packages.show');

// A102 · Новости рынка: лента из источников и переход на оригинал (со счётчиком)
Route::get('/news', [NewsController::class, 'index'])->name('news.index');
Route::view('/bot', 'news.bot')->name('bot'); // A100 · страница о сборщике BanqBot (ссылка в User-Agent)
Route::get('/news/go/{item}', [NewsController::class, 'go'])->whereNumber('item')->middleware('throttle:120,1')->name('news.go');

// A271 · Поиск по сайту: страница результатов и подсказки для окна поиска в шапке
Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:60,1')->name('search');
Route::get('/search/suggest', [SearchController::class, 'suggest'])->middleware('throttle:120,1')->name('search.suggest');

// A18 · Банки, рейтинги, отзывы
Route::get('/banks', [BankController::class, 'index'])->name('banks.index');
Route::get('/banks/{bank:slug}', [BankController::class, 'show'])->name('banks.show');
Route::get('/ratings', RatingController::class)->name('ratings');
// A301 · Авторские рейтинги: критерии и баллы задаёт автор в админке
Route::get('/ratings/author', [AuthorRatingController::class, 'index'])->name('ratings.author');
Route::get('/ratings/author/{rating:slug}', [AuthorRatingController::class, 'show'])->name('ratings.author.show');
// A307 · Плюшки: бизнес-залы, страховки, fast track, консьерж
Route::get('/perks', [PerkController::class, 'index'])->name('perks.index');
Route::get('/perks/{perk:slug}', [PerkController::class, 'show'])->name('perks.show');
// A90 · Народный рейтинг любых предметов: лента отзывов, рейтинг по виду, отзыв о банке/вкладе/карте/пакете/МПС, жалоба
$reviewTypes = implode('|', array_keys(ReviewTargets::TYPES));
Route::get('/reviews', [ReviewController::class, 'index'])->name('reviews.index');
Route::get('/ratings/people/{type?}', [ReviewController::class, 'board'])->where('type', $reviewTypes)->name('ratings.people');
Route::middleware('auth')->group(function () use ($reviewTypes) {
    Route::post('/reviews/{review}/vote', [ReviewController::class, 'vote'])->whereNumber('review')->middleware('throttle:30,1')->name('reviews.vote');
    Route::post('/reviews/{review}/report', [ReviewController::class, 'report'])->whereNumber('review')->middleware('throttle:10,1')->name('reviews.report');
    Route::post('/reviews/{type}/{slug}', [ReviewController::class, 'store'])->where('type', $reviewTypes)->middleware('throttle:6,1')->name('reviews.save');
});

// A37 · Блог: лента, рубрики, теги, RSS, публикация; реакции и комментарии — для вошедших
Route::prefix('blog')->name('blog.')->controller(BlogController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/rss.xml', 'rss')->name('rss');
    Route::get('/c/{category:slug}', 'category')->name('category');
    Route::get('/tag/{tag:slug}', 'tag')->name('tag');
    Route::get('/{post}', 'entry')->name('show'); // A132 · раздел журнала (/blog/reviews) или публикация
    Route::middleware('auth')->group(function () {
        Route::post('/{post:slug}/react', 'react')->middleware('throttle:blog-reactions')->name('react');
        Route::post('/{post:slug}/comments', 'comment')->middleware('throttle:blog-comments')->name('comments.store');
        Route::delete('/comments/{comment}', 'destroyComment')->name('comments.destroy');
    });
});

// A28 · Личный кабинет, избранное, сохранённые сравнения, публичный профиль автора
Route::get('/u/{username}', [ProfileController::class, 'show'])->where('username', '[A-Za-z0-9-]{3,40}')->name('profile.show');
Route::middleware('auth')->group(function () {
    Route::prefix('account')->name('account.')->group(function () {
        Route::get('/', [Account\AccountController::class, 'index'])->name('index');
        Route::get('/reviews', [Account\AccountController::class, 'reviews'])->name('reviews');
        Route::get('/favorites', [Account\AccountController::class, 'favorites'])->name('favorites');
        Route::get('/comparisons', [Account\AccountController::class, 'comparisons'])->name('comparisons');
        Route::get('/settings', [Account\AccountController::class, 'settings'])->name('settings');
        Route::put('/settings/profile', [Account\SettingsController::class, 'profile'])->middleware('throttle:20,1')->name('settings.profile');
        Route::put('/settings/personal', [Account\SettingsController::class, 'personal'])->middleware('throttle:20,1')->name('settings.personal'); // A213
        Route::delete('/settings/avatar', [Account\SettingsController::class, 'destroyAvatar'])->name('settings.avatar.destroy');
        Route::put('/settings/email', [Account\SettingsController::class, 'email'])->middleware('throttle:6,1')->name('settings.email');
        Route::put('/settings/password', [Account\SettingsController::class, 'password'])->middleware('throttle:6,1')->name('settings.password');
        Route::put('/settings/notifications', [Account\SettingsController::class, 'notifications'])->name('settings.notifications');
        Route::delete('/', [Account\SettingsController::class, 'destroy'])->middleware('throttle:3,1')->name('destroy');
    });
    Route::post('/favorites', [FavoriteController::class, 'toggle'])->middleware('throttle:60,1')->name('favorites.toggle');
    Route::post('/comparisons', [ComparisonController::class, 'store'])->middleware('throttle:20,1')->name('comparisons.store');
    Route::put('/comparisons/{comparison}', [ComparisonController::class, 'update'])->name('comparisons.update');
    Route::delete('/comparisons/{comparison}', [ComparisonController::class, 'destroy'])->name('comparisons.destroy');
});

// A55 · Страница автора (основатель TSOY.IN): профиль, соцсети, публикации, поддержка; /donate — короткая ссылка на блок поддержки
Route::get('/author', [AuthorController::class, 'show'])->name('author');
Route::redirect('/donate', '/author#donate', 302)->name('donate');
// A566 · Обложки соцсетей TSOY (бенто-блоки, PNG точного размера рисуются в браузере)
Route::view('/brand', 'brand.covers')->name('brand');

// Вход и регистрация (A18)
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');
    // A392 · аварийный вход сотрудников, когда своя форма выключена, а TSOY ID недоступен
    Route::get('/login/staff', [LoginController::class, 'showStaff'])->name('login.staff');
    Route::post('/login/staff', [LoginController::class, 'loginStaff'])->middleware('throttle:5,1');
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'register'])->middleware('throttle:5,1');
});
Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// A285 · Вход через TSOY ID (SSO): старт и привязка из кабинета (?link=1), возврат, события от сервера SSO
Route::match(['get', 'post'], '/sso/login', [SsoController::class, 'start'])->middleware('throttle:30,1')->name('sso.login');
Route::get('/sso/callback', [SsoController::class, 'callback'])->middleware('throttle:30,1')->name('sso.callback');
Route::post('/sso/backchannel', [SsoController::class, 'backchannel'])->middleware('throttle:120,1')->name('sso.backchannel');
// Ссылка установки из карточки портала ведёт на /sso/install.php?ticket=… — дальше решает админ сайта
Route::get('/sso/install{ext?}', fn (Request $request) => redirect()->route('admin.sso.index', ['ticket' => (string) $request->query('ticket')]))
    ->where('ext', '\.php')->middleware(['auth', EnsureAdmin::class]);

// Админка
Route::prefix('admin')->name('admin.')->middleware(['auth', EnsureAdmin::class])->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');
    Route::get('/settings', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
    // A288 · Вход через TSOY ID: реквизиты по ссылке установки, проверка связи, запасной вход
    Route::get('/sso', [Admin\SsoController::class, 'index'])->name('sso.index');
    Route::post('/sso/install', [Admin\SsoController::class, 'install'])->middleware('throttle:10,1')->name('sso.install');
    Route::put('/sso', [Admin\SsoController::class, 'update'])->middleware('throttle:10,1')->name('sso.update');
    Route::post('/sso/check', [Admin\SsoController::class, 'check'])->middleware('throttle:10,1')->name('sso.check');
    Route::put('/sso/local', [Admin\SsoController::class, 'local'])->middleware('throttle:10,1')->name('sso.local'); // A392
    // A461 · Почта: сервис рассылки, ключ, тестовое письмо
    Route::get('/group', [Admin\GroupController::class, 'index'])->name('group.index'); // A503
    Route::put('/group', [Admin\GroupController::class, 'update'])->middleware('throttle:20,1')->name('group.update');
    Route::get('/chat', [Admin\ChatController::class, 'index'])->name('chat.index'); // A603
    Route::put('/chat', [Admin\ChatController::class, 'update'])->middleware('throttle:20,1')->name('chat.update');
    // A567 · Картинки: WebP-копии, «Обработать сейчас», качество, откат к оригиналам (только admin)
    Route::get('/images', [Admin\ImagesController::class, 'index'])->name('images.index');
    Route::put('/images', [Admin\ImagesController::class, 'update'])->name('images.update');
    Route::post('/images/run', [Admin\ImagesController::class, 'run'])->middleware('throttle:6,1')->name('images.run');
    Route::delete('/images', [Admin\ImagesController::class, 'purge'])->middleware('throttle:6,1')->name('images.purge');
    Route::get('/mail', [Admin\MailController::class, 'index'])->name('mail.index');
    Route::put('/mail', [Admin\MailController::class, 'update'])->middleware('throttle:10,1')->name('mail.update');
    Route::post('/mail/test', [Admin\MailController::class, 'test'])->middleware('throttle:6,1')->name('mail.test');
    Route::put('/settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
    Route::get('/import', [Admin\ImportController::class, 'index'])->name('import.index');
    Route::post('/import/preview', [Admin\ImportController::class, 'preview'])->name('import.preview');
    Route::post('/import', [Admin\ImportController::class, 'store'])->name('import.store');
    // A18 · Рейтинги и модерация отзывов
    Route::get('/ratings', [Admin\RatingController::class, 'index'])->name('ratings.index');
    Route::post('/ratings/snapshot', [Admin\RatingController::class, 'snapshot'])->name('ratings.snapshot');
    Route::get('/ratings/{bank}/edit', [Admin\RatingController::class, 'edit'])->name('ratings.edit');
    Route::put('/ratings/{bank}', [Admin\RatingController::class, 'update'])->name('ratings.update');
    // A303 · Авторские рейтинги: настройки (критерии, шкала, текст) и таблица баллов
    Route::prefix('author-ratings')->name('author-ratings.')->controller(Admin\AuthorRatingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{rating:id}', 'scores')->name('scores');
        Route::put('/{rating:id}/scores', 'saveScores')->name('scores.save');
        Route::get('/{rating:id}/edit', 'edit')->name('edit');
        Route::put('/{rating:id}', 'update')->name('update');
        Route::delete('/{rating:id}', 'destroy')->name('destroy');
    });
    Route::put('/perks/{perk:id}/links', [Admin\PerkLinksController::class, 'update'])->name('perks.links'); // A308
    Route::get('/reviews', [Admin\ReviewController::class, 'index'])->name('reviews.index');
    Route::post('/reviews/bulk', [Admin\ReviewController::class, 'bulk'])->name('reviews.bulk'); // A90
    Route::put('/reviews/{review}', [Admin\ReviewController::class, 'update'])->name('reviews.update');
    Route::delete('/reviews/{review}', [Admin\ReviewController::class, 'destroy'])->name('reviews.destroy');

    // A22/A23 · Обмен данными: импорт (dry-run → применить), экспорт, схема, токены API, история
    Route::prefix('exchange')->name('exchange.')->controller(Admin\ExchangeController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/check', 'check')->name('check');
        Route::post('/apply', 'apply')->name('apply');
        Route::get('/export', 'export')->name('export');
        Route::get('/schema', 'schema')->name('schema');
        Route::get('/template/{entity}/{format}', 'template')->name('template');
        Route::get('/history/{import}', 'show')->name('show');
        Route::get('/tokens', 'tokens')->name('tokens');
        Route::post('/tokens', 'issueToken')->name('tokens.store');
        Route::delete('/tokens/{token}', 'revokeToken')->name('tokens.destroy');
    });
    // A39 · Табличный редактор («как Excel»): строки любой сущности, вставка из Excel, сохранение через движок обмена
    Route::prefix('exchange/grid')->name('exchange.grid')->controller(Admin\GridController::class)->group(function () {
        Route::get('/', 'index')->name('.index');
        Route::get('/{entity}', 'show')->name('');
        Route::get('/{entity}/rows', 'rows')->name('.rows');
        Route::post('/{entity}', 'save')->middleware('throttle:60,1')->name('.save');
    });

    // A330 · Тарифы таблицей: карты, пакеты, ставки вкладов, кредиты; A331 — история записи
    Route::prefix('tariffs')->name('tariffs.')->controller(Admin\TariffController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{kind}', 'show')->name('show');
        Route::get('/{kind}/rows', 'rows')->name('rows');
        Route::get('/{kind}/history/{id}', 'history')->whereNumber('id')->name('history');
    });

    // A63 · Виджеты: меню шапки и боковое, блоки главной — порядок, состав, настройки
    Route::get('/widgets', [Admin\WidgetController::class, 'index'])->name('widgets.index');
    Route::put('/widgets/{area}', [Admin\WidgetController::class, 'save'])->name('widgets.save');
    Route::delete('/widgets/{area}', [Admin\WidgetController::class, 'reset'])->name('widgets.reset');

    // A40 · Бегущая строка и официальные курсы валют
    Route::get('/ticker', [Admin\TickerController::class, 'edit'])->name('ticker.edit');
    Route::put('/ticker', [Admin\TickerController::class, 'update'])->name('ticker.update');
    Route::get('/currency', [Admin\CurrencyController::class, 'index'])->name('currency.index');
    Route::put('/currency', [Admin\CurrencyController::class, 'update'])->name('currency.update');
    Route::post('/currency/{country}/sync', [Admin\CurrencyController::class, 'sync'])->middleware('throttle:10,1')->name('currency.sync');
    // A316 · ставка и инфляция: статус источника, «обновить сейчас», ручной ввод
    Route::get('/macro', [Admin\MacroController::class, 'index'])->name('macro.index');
    Route::post('/macro/{country}', [Admin\MacroController::class, 'store'])->name('macro.store');
    Route::post('/macro/{country}/sync', [Admin\MacroController::class, 'sync'])->middleware('throttle:10,1')->name('macro.sync');
    Route::delete('/macro/value/{rate}', [Admin\MacroController::class, 'destroy'])->name('macro.destroy');

    // A55 · Автор, соцсети (счётчики подписчиков), поддержка проекта
    Route::get('/author', [Admin\AuthorController::class, 'edit'])->name('author.edit');
    Route::put('/author', [Admin\AuthorController::class, 'update'])->name('author.update');
    Route::post('/author/refresh', [Admin\AuthorController::class, 'refresh'])->middleware('throttle:10,1')->name('author.refresh');

    // A34 · База данных: переключение SQLite ⇄ MySQL с переносом данных (только admin)
    Route::get('/database', [Admin\DatabaseController::class, 'index'])->name('database.index');
    Route::post('/database/test', [Admin\DatabaseController::class, 'test'])->middleware('throttle:20,1')->name('database.test');
    Route::post('/database/switch', [Admin\DatabaseController::class, 'switch'])->middleware('throttle:5,1')->name('database.switch');
    Route::post('/database/restore', [Admin\DatabaseController::class, 'restore'])->middleware('throttle:5,1')->name('database.restore');
    Route::post('/database/backup', [Admin\DatabaseController::class, 'backup'])->middleware('throttle:4,1')->name('database.backup'); // A588
    Route::get('/database/backup/{file}', [Admin\DatabaseController::class, 'download'])->name('database.backup.download');

    // A37 · Редактор публикаций: загрузка картинок, поиск связей и вставок, превью вставки
    Route::post('/blog/upload', [Admin\BlogController::class, 'upload'])->middleware('throttle:60,1')->name('blog.upload');
    Route::get('/blog/lookup', [Admin\BlogController::class, 'lookup'])->name('blog.lookup');
    Route::get('/blog/embed', [Admin\BlogController::class, 'embed'])->name('blog.embed');
    // A253 · Недостающие картинки: чужие картинки в текстах → свой файл
    Route::get('/blog/broken-images', [Admin\BrokenImagesController::class, 'index'])->name('broken-images.index');
    Route::post('/blog/broken-images/{post}/upload', [Admin\BrokenImagesController::class, 'upload'])->whereNumber('post')->middleware('throttle:60,1')->name('broken-images.upload');
    Route::post('/blog/broken-images/{post}/fetch', [Admin\BrokenImagesController::class, 'fetch'])->whereNumber('post')->middleware('throttle:30,1')->name('broken-images.fetch');

    // A43 · Перенос с WordPress: пробный прогон, шаги переноса, отчёт (только admin — проверка в контроллере)
    Route::prefix('wordpress')->name('wordpress.')->controller(Admin\WordPressController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/scan', 'scan')->middleware('throttle:10,1')->name('scan');
        Route::post('/step', 'step')->middleware('throttle:120,1')->name('step');
        Route::post('/fill', 'fill')->middleware('throttle:120,1')->name('fill'); // A52 · пропавшие файлы с запасной копии
        Route::post('/covers', 'covers')->middleware('throttle:120,1')->name('covers'); // A250 · потерянные обложки
        Route::get('/report', 'report')->name('report');
        Route::post('/reset', 'reset')->name('reset');
    });

    // A51 · Реклама: обзор, статистика, настройки показа и ads.txt
    Route::get('/ads', [Admin\AdsController::class, 'index'])->name('ads.index');
    Route::put('/ads', [Admin\AdsController::class, 'update'])->name('ads.update');
    // A46 · Страна в плашке админки и библиотека флагов (свои флаги — загрузка/замена)
    Route::post('/country', Admin\CountryScopeController::class)->name('country');
    Route::get('/flags', [Admin\FlagController::class, 'index'])->name('flags.index');
    Route::post('/flags', [Admin\FlagController::class, 'store'])->middleware('throttle:30,1')->name('flags.store');
    Route::delete('/flags/{code}', [Admin\FlagController::class, 'destroy'])->where('code', '[a-z0-9-]+')->name('flags.destroy');

    // A110 · Версии и журнал изменений
    Route::get('/changelog', Admin\ChangelogController::class)->name('changelog');
    // A101 · Новости рынка: собрать источник сейчас, проверить без записи, модерация, «в журнал»
    Route::post('/news-sources/run-all', [Admin\NewsController::class, 'runAll'])->middleware('throttle:6,1')->name('news.run-all'); // A106
    Route::post('/news-sources/{source}/run', [Admin\NewsController::class, 'run'])->middleware('throttle:20,1')->name('news.run');
    Route::post('/news-sources/{source}/preview', [Admin\NewsController::class, 'preview'])->middleware('throttle:20,1')->name('news.preview');
    Route::post('/news/{item}/moderate', [Admin\NewsController::class, 'moderate'])->name('news.moderate');
    Route::post('/news/{item}/draft', [Admin\NewsController::class, 'draft'])->name('news.draft');
    // A104 · Сбор данных продуктов: очередь проверки, «было → стало», применить / отклонить
    Route::prefix('harvest')->name('harvest.')->controller(Admin\HarvestController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/upload', 'upload')->middleware('throttle:20,1')->name('upload');
        Route::post('/apply-all', 'applyAll')->middleware('throttle:6,1')->name('apply-all'); // A349
        Route::post('/sources/{source}/run', 'run')->middleware('throttle:10,1')->name('run');
        Route::get('/{harvest}', 'show')->whereNumber('harvest')->name('show');
        Route::post('/{harvest}/apply', 'apply')->whereNumber('harvest')->name('apply');
        Route::post('/{harvest}/reject', 'reject')->whereNumber('harvest')->name('reject');
    });

    // A24 · Глобальный поиск по админке
    Route::get('/search', Admin\SearchController::class)->name('search');

    // A24 · Универсальный CRUD: страны, банки, вклады, ставки, пользователи; A32 — карты, пакеты, платёжные системы, уровни (App\Admin\ResourceRegistry)
    Route::prefix('{key}')->name('resource.')->whereIn('key', app(ResourceRegistry::class)->keys())->controller(Admin\ResourceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/bulk', 'bulk')->name('bulk');
        Route::post('/lookup/{lookup}', 'lookup')->where('lookup', '[a-z_]+')->middleware('throttle:30,1')->name('lookup'); // A182
        Route::get('/{id}/edit', 'edit')->whereNumber('id')->name('edit');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });
});

// A110 · Что нового: версии сайта и изменения
Route::get('/changelog', ChangelogController::class)->name('changelog');

// A51 · Своя реклама: учёт показов и «Скрыть», переход по объявлению. A50 · ads.txt
Route::post('/ads/e', [AdController::class, 'event'])->middleware('throttle:120,1')->name('ads.event');
Route::get('/ads/c/{token}', [AdController::class, 'click'])->middleware('throttle:60,1')->where('token', '[A-Za-z0-9.\-]+')->name('ads.click');
Route::get('/ads.txt', [AdController::class, 'adsTxt'])->name('ads.txt');
// A67 · Манифест для «На экран Домой» и вкладок: имя сайта из настроек, знак TA
// A602 · заставка и полоса окна — цвет страницы в теме по умолчанию; быстрые переходы с иконки; ?v= у иконок:
// адрес меняется вместе с картинкой, иначе установленное приложение держит старую
Route::get('/site.webmanifest', function () {
    $page = settings('theme.default', 'light') === 'dark' ? '#09090b' : '#efeff1';
    $icon = fn (string $file, int $size, string $purpose) => ['src' => brand_icon($file), 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $purpose];

    return response()->json([
        'id' => '/', 'name' => settings('site.name'), 'short_name' => settings('site.name'),
        'description' => settings('site.description'), 'lang' => 'ru', 'dir' => 'ltr',
        'start_url' => '/', 'scope' => '/', 'display' => 'standalone',
        'background_color' => $page, 'theme_color' => $page,
        'icons' => [
            $icon('icon-192.png', 192, 'any'), $icon('icon-512.png', 512, 'any'),
            $icon('icon-maskable-192.png', 192, 'maskable'), $icon('icon-maskable-512.png', 512, 'maskable'),
        ],
        'shortcuts' => [
            ['name' => 'Вклады', 'url' => route('deposits.index', absolute: false)],
            ['name' => 'Карты', 'url' => route('cards.index', absolute: false)],
            ['name' => 'Сравнение', 'url' => route('compare.index', absolute: false)],
            ['name' => 'Рейтинги', 'url' => route('ratings', absolute: false)],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
})->name('manifest');

// A503 · Общая настройка облака группы TSOY для всех сайтов группы: открыта всем (CORS *), виджет шлёт запрос без кук, кэш минута
// A603 · Билет вошедшего для окна чата поддержки
Route::get('/chat/ticket', \App\Http\Controllers\ChatTicketController::class)->middleware('throttle:60,1')->name('chat.ticket');
Route::get('/group/config.json', fn () => response()->json(\App\Support\Group\GroupConfig::public(), 200, [
    'Access-Control-Allow-Origin' => '*',
    'Cache-Control' => 'public, max-age=60',
    'X-Content-Type-Options' => 'nosniff',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->name('group.config');

// A251 · Карта сайта и robots.txt — адреса от APP_URL (после переезда на tsoy.in меняются сами)
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', fn () => response(implode("\n", [
    // A401 · адреса с параметрами (фильтры, сортировки) закрыты: краулеры перебирали десятки тысяч сочетаний /banks?can[]=…
    'User-agent: *', 'Disallow: /admin', 'Disallow: /account', 'Disallow: /install', 'Disallow: /news/go/',
    'Disallow: /*?', 'Allow: /*?page=', '', 'Sitemap: '.route('sitemap'), '',
]), 200, ['Content-Type' => 'text/plain; charset=UTF-8']))->name('robots');

// A42 · Страницы по адресу /{slug} и редиректы со старых адресов (WordPress tsoy.in, A43) — после всех маршрутов
Route::fallback(PageController::class)->name('page.fallback');
