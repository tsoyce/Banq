# Реестр проекта TSOY.IN · Banq

> Карта кода: что где лежит, что от чего зависит, какие переменные и функции есть.
> **Правило:** любой PR, который добавляет модуль, таблицу, переменную, маршрут или настройку, обновляет этот файл.
> Метки `A01…` связывают код с записями в [JOURNAL.md](JOURNAL.md) — их же видно в комментариях в коде.
> **Что где на сайте и в админке, цепочки «собрать → проверить → применить», способы внести данные** — [MAP.md](MAP.md) (A366, сверяется тестом `FunctionalMapTest`).

## 1. Дерево проекта

```
app/
├─ Admin/ Navigation (A70 карта админки: группы меню, крошки, ⌘K, быстрые действия), Resource (A24 описание ресурса: колонки, поля, фильтры, массовые действия; A70 applySearch; A106 headerActions — кнопки в шапке списка), ResourceRegistry,
│         Resources/{Country,Bank,DepositProduct,DepositRate,User}Resource   A24
│         Resources/{Card,ServicePackage,PaymentSystem,CardTier}Resource   A32 (раздел меню «Карты»)
│         Resources/LoanResource   A83 (Каталог → Кредиты)
├─ Console/Commands/ banq:import, banq:export, banq:schema, banq:token   A22 A23
├─ Enums/DepositType.php ............ A07 типы вкладов КФГД + подписи из Excel (режим операций)
├─ Enums/DepositKind.php ............ A200 вид вклада: standard / education / housing / long_term (ПДС) / islamic / other; особые не смешиваются с обычными
├─ Enums/BankKind.php ............... A200 тип организации: universal / housing (Отбасы) / development (ДОМ.РФ, БРК) / islamic / digital / specialized; typicalFeatures()
├─ Enums/BankFeature.php ............ A200 возможности банка (banks.features): accounts, cards, salary, deposits, loans, mortgage, transfers, business
├─ Support/DepositTerms.php ......... A201 справочники: PERIODS (daily…end), TO (deposit/account/choice), EARLY (keep_rate…forbidden), NO_PENALTY; подписи словами
├─ Enums/RatingKind.php ............. A18 вид рейтинга: author / objective / people (подпись, иконка, цвет серии)
├─ Http/
│  ├─ Middleware/EnsureInstalled.php  A03 глобальный: .env/APP_KEY, редирект на /install
│  ├─ Middleware/EnsureAdmin.php .... A09 вход в /admin; A621 модератор и тестер — по App\Support\StaffAccess
│  ├─ Middleware/CountryPrefix.php .. A374 глобальный: /kz/deposits → /deposits со страной kz (атрибут country_prefix)
│  ├─ Middleware/ResolveCountry.php . A21 текущая страна витрины (префикс A374 → ?country= → cookie → настройка)
│  ├─ Middleware/GuestPageCache.php . A563 web, между ResolveCountry и Typography: готовый HTML страниц витрины для гостей (ROUTES, без параметров, без флеша и своих объявлений) на banq.page_cache.ttl; ключ — страна + путь, версия и отпечаток сборки внутри записи (A584); CSRF-метка; Post::countView на выдаче; версия растёт на eloquent.saved/deleted, кроме SILENT (AppServiceProvider)
│  ├─ Middleware/Typography.php ..... A36 неразрывные пробелы в HTML-ответах (web, после ResolveCountry) → Support/Typograph
│  ├─ Middleware/BotThrottle.php ..... A400 глобальный, сразу после CanonicalHost: краулер на адресе с параметрами (кроме ?page=) → 429 после BANQ_BOTS_PER_MINUTE (20) показов в минуту с IP
│  ├─ Middleware/PerfWatch.php ....... A291 первым в цепочке: медленный показ (BANQ_PERF_SLOW_MS / BANQ_PERF_SLOW_QUERIES) → лог perf (storage/logs/perf-*.log); A554 заголовок Server-Timing (boot, app, db)
├─ Middleware/CanonicalHost.php .. A317 первый глобальный: хост из BANQ_HOST_ALIASES (bank.tsoy.in, www.tsoy.in) → 301 на APP_URL, только GET/HEAD
├─ Middleware/TrailingSlash.php .. A44 глобальный: /адрес/ → один 301 (сразу по «Редиректам»); вместо правила .htaccess
│  ├─ Middleware/AuthenticateApiToken A23 Bearer-токен для /api/v1, право read|write|delete (delete — A39)
│  └─ Controllers/
│     ├─ HomeController.php ......... A10 главная-дашборд
│     ├─ DepositController.php ...... A14 каталог вкладов, карточка, сравнение
│     ├─ BankController.php ......... A18 каталог банков /banks, страница банка
│     ├─ RatingController.php ....... A18 страница рейтингов /ratings
│     ├─ ReviewController.php ....... A18 отзыв (создать/править), «полезно»; A90–A92 отзыв о любом предмете, жалоба, лента /reviews, рейтинг вида /ratings/people/{type}
│     ├─ Auth/RegisterController .... A18 регистрация посетителей (роль user) → A28 в кабинет
│     ├─ Account/AccountController .. A28 кабинет: обзор, мои отзывы, избранное, сравнения, настройки
│     ├─ Account/SettingsController . A28 профиль+аватар, почта, пароль, уведомления, удаление аккаунта
│     ├─ ProfileController .......... A28 публичная карточка автора /u/{username}
│     ├─ FavoriteController ......... A28 избранное (вклад/банк), JSON или редирект
│     ├─ ComparisonController ....... A28 сохранённые сравнения: сохранить, переименовать, удалить; A53 любого вида (type)
│     ├─ CompareController .......... A53 раздел /compare (все виды) и /compare/{type} (общая таблица; вклады/карты → свои страницы)
│     ├─ Install/InstallController .. A03 мастер установки (3 шага)
│     ├─ Auth/LoginController ....... A09 вход/выход
│     ├─ Api/ExchangeController ..... A23 /api/v1: schema, export, {entity}, import, imports; A39 about (без токена), openapi.json, POST/DELETE {entity}, Idempotency-Key, постранично + updated_since
│     └─ Admin/{Dashboard,Settings,Import}Controller  A05 A08 A09 (A24: обзор со «здоровьем данных»; A70: бенто по группам, «Требует внимания», последние правки)
│        Admin/ResourceController ... A24 универсальный CRUD по App\Admin\Resource (+ /bulk)
│        Admin/ExchangeController ... A22 обмен данными: check (dry-run) → apply, export, schema, шаблоны, токены
│        Admin/GridController ....... A39 табличный редактор «как Excel»: show, rows (экспорт с _id + подсказки), save (dry-run/запись, allowDelete)
│        Admin/TariffController ..... A330 тарифы таблицей: show (колонки из TariffSheets), rows (GridController::rows + отметки правок, названия вкладов), history (A331: правки полей, цепочка ставок)
│        Admin/SearchController ..... A24 поиск ⌘K (JSON); A70 — все ресурсы роли по Navigation, в пределах стран сотрудника
│        Admin/{Rating,Review}Controller ... A18 авторская оценка + данные банка, снимок; модерация отзывов
├─ Models/ Setting, Bank, DepositProduct, DepositRate, Import, User, Rating (A18), Review (A18), Country (A21), ApiToken (A23), Favorite (A28), SavedComparison (A28), UserIdentity (A209)
├─ Models/ PaymentSystem, CardTier, Card, ServicePackage (A30) · Enums/CardKind (A30: debit/credit/prepaid) · Enums/CardAudience (A54: personal/business — физлицам/бизнесу)
├─ Http/Controllers/ CardController (каталог, карточка, сравнение), PaymentSystemController, ServicePackageController  A33
├─ Services/Database/DatabaseSwitcher  A34 переключение SQLite ⇄ MySQL: миграции, перенос таблиц, копии .env, откат; A38 только таблицы своей базы, explain() ошибок SQL; A41 пересоздание остатков прошлой попытки
├─ Http/Controllers/Admin/DatabaseController  A34 /admin/database (только admin)
├─ Services/Database/Backup.php ... A588 ночная копия базы (SQL, 14 дней + 8 воскресных) и public/uploads → storage/app/backups; проверка после записи; docs/BACKUP.md
├─ Services/Deposits/RateAlerts ... A589 рассылка «Ставки в избранном»: очередь settings.rate_alerts.queue {id: с какого момента}, отметка — до первого письма
├─ Http/Middleware/SecurityHeaders . A591 nosniff, X-Frame-Options, Referrer-Policy, Permissions-Policy; файлы Apache — public/.htaccess
├─ Support/SafeSvg.php ............ A591 проверка чужого SVG по списку разрешённых тегов (загрузки, флаги, логотип, картинки с сайтов)
├─ Support/Media/RemoteCopies.php . A595 копии чужих картинок в public/uploads/remote (webp ≤ 960), справочник storage/app/remote-images.php; вывод — local_img() в helpers
├─ Services/Currency/ CurrencyRates (scoped: sync, backfill, ensureFresh → defer, board — A160 `since`: в выходные изменение к последнему другому курсу, available, статус в кеше), RateProvider,
├─ Services/Macro/ MacroIndicators (A310: sync, board — текущее/изменение/next/история, put — ручной ввод, ensureFresh), MacroProvider, Providers/CbrMacroProvider (A311), NbrkMacroProvider (A312), Html (разбор таблиц); Ticker/Sources/MacroSource (A315); Admin/MacroController (A316); виджеты `macro` (A314) и настройка `pulse.second` (A313)
├─ Support/Tariffs/ TariffSheets (A330: какие поля — тарифы, группы, подписи, единицы, закреплённые колонки), ChangeLog (A331: журнал правок полей; пишут DataExchange::runRow и ResourceController::update), RecordChanges (A334: последние правки записи для карточки в админке)
│                    Providers/{Nbrk (KZ), Cbu (UZ), Cbr (RU)}Provider   A40 официальные курсы центробанков
├─ Services/Ticker/ Ticker (scoped: группы ленты, длительность круга), TickerSource, Sources/{Currency,DepositRates,Text}Source   A40
├─ Models/CurrencyRate · Support/CurrencyInfo (название, знак, флаг валюты)   A40
├─ Http/Controllers/Admin/{Ticker,Currency}Controller   A40 /admin/ticker, /admin/currency
├─ views: partials/ticker (лента), partials/fx-card (карточка на главной), admin/ticker/edit, admin/currency/index   A40
├─ Support/Changelog (releases, current, version, isFresh, deployed, gitHead, parseOrFail)   A110 журнал изменений из changelog/*.md
├─ Http/Controllers/ChangelogController (/changelog), Admin/ChangelogController (/admin/changelog) · views: changelog/index, admin/changelog/index · css/changelog.css   A110
├─ Services/Cards/ CardCatalog (scoped), CardFilters, CardScore (оценка 1–5 к рынку), CardOffer  A33
├─ Models/Loan · Enums/LoanKind (A80: 8 видов, аудитория по умолчанию, сумма/срок калькулятора, fromLabel)
├─ Services/Loans/ LoanCatalog (scoped), LoanFilters (URL ⇄ фильтры + сумма/срок), LoanScore (оценка 1–5 к программам того же вида), LoanOffer (+ платёж, переплата), LoanMath (аннуитет, дифф., график)  A81
├─ Http/Controllers/LoanController (каталог, страница кредита)  A84 · Services/Exchange/Entities/LoanEntity  A82 · Compare/Types/LoanCompare  A86
├─ views: loans/{index,_results,_offer,show} · css/loans.css  A84 A87 (вставка в статью — общие blog/embeds, A578)
├─ Services/Compare/ CompareRegistry (TYPES, SOON, forRequest), CompareType (items, head, rows, url, stored),
│                    Types/{Deposit,Card,Package,Bank,PaymentSystem}Compare   A53 универсальное сравнение; LoanCompare — A86
│                    CompareExtras (authorRows, perkRows) A440 — авторские рейтинги и плюшки строками в любом виде
│                    CompareType::pick/pickQuery/pickColumns/accusative A441 — «Добавить» с поиском на странице сравнения
├─ views: compare/{index,show,_tabs}, partials/compare-toggle ($type, $item, $wide, $class)   A53
│         compare/_rows (строки формата rows(): $items, $rows, $spare, $diff) A440 · compare/_add (окно «Добавить»: $type, $ids, $plate) A441
├─ Services/Exchange/Entities/ PaymentSystem, CardTier, Card, ServicePackage Entity + Concerns/ResolvesBank  A31
├─ Services/Exchange/Entities/PerkEntity  A367 плюшки в обмене (`perks`): ключ slug/name, kind понимает русские подписи, `links` — «тип:slug» или {key, visits, unlimited, terms}, заменяет связи целиком; PerkResource::exchangeEntity → «Экспорт» и «Таблица» в списке
├─ Models/ Post, PostCategory, Tag, PostReaction, Comment  A37 журнал; Post::LINK_TYPES, cascade(), syncLinks(), about()
├─ Models/PostSection ............. A130 раздел журнала (первый уровень над рубриками); cached() (A275: в кеше post_sections.v2 — массивы атрибутов, модели — раз за запрос в контейнере post_sections.memo), findCached(), url() → /blog/{slug}; Post::saving — раздел из рубрики
├─ database/data/kz/*.json ........... пакеты обмена с первоисточниками: cards-2026-11 (A105), deposits/cards-2026-12 (A340–A342), -12b (A343–A345), -12c (A346–A348); uz/deposits-2026-12 (A370–A371); ru/deposits-2026-12 (A390–A391); ru/cards-2026-12, kz/data-2026-12d (A420–A423), источники-файлы ставят миграции
├─ database/data/journal-sections.php  A131 разделы перенесённых с WordPress публикаций (адрес → раздел), читает миграция
├─ Support/Blog/ HtmlSanitizer (белый список тегов/атрибутов), PostRenderer (оглавление, якоря, живые вставки, таблицы), EmbedCard (A578 · данные живой карточки любого вида: лицо, цифры, чипы → views blog/embeds/{row,card,compare,_visual}), YoutubeThumbs (превью видео в public/uploads/yt, A285)  A37
│                Gallery — галереи <figure data-gallery=grid|grid-2|grid-3|masonry|slider>, старые галереи WP → этот формат  A52
├─ Http/Controllers/BlogController (лента, рубрика, тег, статья, реакции, комментарии, RSS)  A37
├─ Http/Controllers/Admin/BlogController (загрузка картинок, поиск связей, превью вставки)  A37
├─ Admin/Resources/{Post,PostCategory,Comment}Resource  A37 (раздел меню «Блог»; PostResource — свой редактор admin.posts.editor)
├─ Admin/Resources/PostSectionResource  A136 Контент → Разделы журнала (адрес не может совпасть с публикацией); у публикации и рубрики — поле «Раздел»
├─ Services/Exchange/Entities/ PostCategoryEntity, PostEntity (tags, links «type:slug», body или body_markdown)  A37; A136 PostSectionEntity (`post_sections`), поле `section` у публикаций и рубрик
├─ Models/Page (posts.type = page; nav(), кеш pages.nav), Models/Redirect (normalize, match, remember)  A42
├─ Admin/Resources/{Page,Redirect}Resource  A42 (Page — тот же редактор admin.posts.editor с $isPage; Redirect — Сайт → Редиректы)
├─ Support/Blog/BrokenImages + Http/Controllers/Admin/BrokenImagesController  A253 чужие картинки в текстах → свой файл (list/openUrl/replace/store/fetch)
├─ Http/Controllers/SitemapController  A251 /sitemap.xml (view seo/sitemap, кеш 1 ч); /robots.txt — замыкание в routes/web.php
├─ Http/Controllers/PageController .. A42 Route::fallback: страница /{slug} → редирект со старого адреса → 404; redirectFor() — и для 404 на маршрутах (bootstrap/app.php)
├─ Services/WordPress/ WpSource (REST API → снимок), WxrReader (файл экспорта WXR → тот же снимок), WpContent (scan — проверка на взлом,
│                     transform — HTML WordPress → журнал), WpMedia (проверка по сигнатуре, код внутри, перекодирование GD без EXIF, ≤ 2400px),
│                     WpImporter (scan/plan → step по бюджету времени → report; состояние storage/app/wordpress/{state,snapshot}.json)  A43; переименованные оригиналы «-scaled-1» — A44;
│                     fillMissing(mirror) — пропавшие свои картинки с запасной копии сайта (old.tsoy.in), опция mirror — A52;
│                     wpCover/coverAudit/fillCovers(mirror, firstImage) — сверка и возврат обложек, меняется только cover — A250
├─ Console/Commands/WordPressImportCommand  A43 banq:wp-import --url= | --file= [--dry-run] [--resume] [--update] [--no-external] [--author=] [--mirror=]; --fill-missing --mirror=https://old.tsoy.in (A52); --covers [--dry-run] [--mirror=] [--first-image] (A250)
├─ Http/Controllers/Admin/WordPressController  A43 /admin/wordpress (только admin): scan, step (JSON), report (JSON-файл), reset; fill (A52, JSON); covers (A250, JSON)
├─ Models/CodeSnippet · Services/Ads/Snippets  A50 коды счётчиков и сетей (gtag, gtm, metrika, adsense, свой HTML) → layouts/app: head, body_start, body_end; adsTxtLines()
├─ Models/{AdSlot,AdCampaign,AdCreative,AdStat} · Services/Ads/AdServer  A51 своя реклама: pick(слот) → объявление/код сети, inject() в статью, sign/verify меток, record() показов и кликов, частота и «скрыть» (cookie)
├─ Http/Controllers/AdController ... A51 POST /ads/e (показы, «скрыть»), GET /ads/c/{метка} (клик → 302); A50 GET /ads.txt
├─ Http/Controllers/Admin/AdsController  A51 /admin/ads: статистика 30 дней, настройки показа, ads.txt
├─ Admin/Resources/{AdCampaign,AdCreative,AdSlot,CodeSnippet}Resource  A51 раздел меню «Реклама»; A50 Сайт → «Коды и счётчики» (только admin)
├─ views: ads/slot (место; @include('ads.slot', ['slot' => key])), admin/ads/{index,_slot-aside,_campaign-aside,_creative-aside}; css/ads.css, js/ads.js   A51
├─ Support/Navigation .............. A57 пункты меню витрины: разделы по ключу, пилюли шапки, группы бокового меню
├─ Widgets/WidgetRegistry .......... A60 виджеты: зоны (header, sidebar, home_top, home_main, home_aside, A617 home_bottom, A178 blog_aside), виды с полями, набор по умолчанию, for(зона) — кэш `widgets.v`, фильтр по стране
├─ Widgets/WidgetData ............. A61 данные виджетов главной (scoped на запрос): hero, news, trending, journal, pulse, deposits, products, ratings, fx, calc, tags, html; показанное выше не повторяется; A135 journal_sections (разделы журнала плитками), у news и journal — настройка «Раздел журнала» (slug)
├─ Support/LineArt ............... A614 предмет для рисунка линиями по заголовку публикации или разделу (силуэты — resources/js/line-masks.js)
├─ Support/Market::byTerm ........ A616 лучшие ставки по срокам, по одной на банк
├─ Models/Widget · Http/Controllers/Admin/WidgetController  A60 A63 админка → Контент → Виджеты: зона целиком (порядок = порядок строк), сброс к набору по умолчанию; 403 сотруднику с ограничением по странам
├─ views: home (A61 главная из виджетов), widgets/{_item,_head,hero,author (A262),pulse,news,trending,journal,journal_sections,banner,deposits,products,ratings,fx,actions,calc,tags,ad,html}, admin/widgets/index · css/home.css   A62 A63
├─ Support/Founder ................. A55 основатель (settings author.user_id, иначе первый админ): user(), is(), urlFor() — подпись автора ведёт на /author
├─ Services/Crawl/ Fetcher (A100: вежливый загрузчик — свой UA, robots.txt (RobotsTxt, кеш сутки), Crawl-delay/пауза на сайт, ETag/Last-Modified, лимит размера, запрет внутренних адресов), FetchResult, CrawlBlocked
├─ Services/News/ NewsCollector (A100: run/preview/runDue/ensureFresh → defer/prune/toDraft), FeedParser (RSS 2.0, RDF, Atom, JSON Feed, HTML по CSS-селекторам; русские даты), EntityLinker (банки страны и МПС по названию/алиасам/коду), NewsTriage (A230: очки темы «банки и финансы», причины спорности, вердикт publish/review/drop, рубрика THEMES; retriage)
├─ Services/Harvest/ HarvestManager (A103: run/collect/queue → dry-run → harvests, apply через DataExchange source=parser, reject, parseWithMeta, dataFiles), TableExtractor (HTML-таблица → строки сущности)
├─ Services/Social/SocialStats ...... A55 соцсети: NETWORKS (подпись, цвет, способ счёта), profiles() (число API → ручное), refresh() (YouTube API, t.me / Bot API, VK API, GitHub), ensureFresh() (defer, 12 ч), compact(), handle()
├─ Services/Search/ SiteSearch (A270: поиск по витрине — банки, журнал, карты, вклады, кредиты, пакеты, МПС и уровни карт, новости, страницы; слова AND, продукт и по имени банка, регистр и ё/е на любой БД — `banq_fold()` на SQLite, повтор в другой раскладке, очки в PHP), Highlight (A270: `<mark>` с экранированием)
├─ Http/Controllers/SearchController  A271 /search (страница, вкладки `type`), /search/suggest (JSON окна поиска) · views: search/index, partials/search-palette · css/search.css   A272 A273
├─ Http/Controllers/AuthorController  A55 /author: профиль, соцсети, публикации автора (X-Partial: posts, ?c=рубрика), поддержка
├─ Http/Controllers/Admin/AuthorController  A55 /admin/author: автор, соцсети (порядок, ручные числа, видимость), ключи API (не отдаются в HTML), донаты; refresh
├─ views: author/show, admin/author/edit, partials/{socials (grid|row), social-icon (знаки сетей), donate (полный | compact)} · css/author.css · public/images/brand/ta-500.png (монограмма TA)  A55
├─ views: brand/covers (A564) · /brand: обложки соцсетей; исходник — артефакт «Обложки TSOY», в Blade его переносит to-banq.py (banq/brand/social/bento)
├─ Notifications/ReviewModerated .... A28 письмо автору: опубликован / отклонён / ответ банка (если включено)
├─ Notifications/RateChangesDigest .. A373 письмо «Ставки в избранном»: было → стало по избранным вкладам
├─ Services/Deposits/RateChanges ..... A373 изменения ставок: новая действующая ставка, закрывшая прежнюю с тем же ключом
├─ Services/
│  ├─ Installer/ EnvironmentChecker, EnvWriter, DatabaseConfigurator   A03
│  ├─ Import/ DepositSheetParser (чтение), DepositImporter (запись)   A08 — старая «матрица Excel», A21 учитывает страну
│  ├─ Exchange/ DataExchange (parse/import/export/render), EntityRegistry (+schema), Entity (поля, типы, normalize, persist),
│  │            Entities/{Country,Bank,DepositProduct,DepositRate}Entity, Formats/{Json,Csv,Xlsx}Format (+Tabular), A39: Formats/{Xml,Yaml,Ndjson}Format, CsvFormat("\t") = TSV, OpenApi (спецификация из реестра); служебные поля строки _id/_delete (DataExchange::meta, Entity::locate/remove),
│  │            ImportOptions (mode, dryRun, country, source; A590 countryIds — страны сотрудника, проверка в ImportContext::guard по Entity::countryPath), ImportContext, ImportReport, RowError   A22
│  └─ Deposits/ DepositCatalog (подбор, сетка, история, похожие), DepositFilters (URL ⇄ фильтры),
│               DepositOffer (вклад + лучшая ставка), Income (доход по ГЭСВ/капитализации)   A14
│  ├─ Banks/ BankDirectory (по банку: лучшая ставка ₸, число вкладов, типы)   A18
│  ├─ Ratings/ ObjectiveRating (расчёт из данных), PeopleRating (байес. среднее отзывов; A90 — через ReviewStats::board('bank')),
│  │           RatingBoard (три оценки, места, ▲▼, snapshot), BankScore (DTO)   A18
│  └─ Reviews/ ReviewTargets (что можно оценить: bank, deposit, card, loan (A94), package, payment_system — класс, подписи, критерии, адрес, банк и страна предмета),
│              ReviewStats (scoped: народная оценка предмета/вида — байес, распределение, критерии, % «рекомендую», лидеры),
│              ReviewFeed (лента на странице предмета + свой отзыв), ReviewFlags (метки модератору)   A90–A93
├─ Support/ Installation (признак установки), Settings (настройки+кеш), Market (срез рынка, A21 — по стране)  A03 A05 A13
│          CurrentCountry (текущая страна, scoped)  A21
│          CountryUrl (адрес страны, canonical/hreflang разделов-каталогов, переключатель)  A374
│          Username (генерация/правила адреса профиля), Countries (страны для анкеты, ISO-2)  A28; Countries::all()/phoneCode() — + справочник стран A180 (A212)
│          Profile/ProfileFields (видимость личных данных, факты карточки, телефон E.164, возраст)  A210
│          Profile/OidcClaims (профиль ⇄ claims OIDC: toClaims, apply — слияние без перезаписи своего, provider+sub; PROVIDERS: tsoy-id → id.tsoy.my)  A211
│          Sso/SsoConfig (реквизиты, ready(), localLogin()), Sso/SsoClient (authorize, token, RS256 по JWKS, проверка секрета, билет установки), Sso/SsoUsers (sub → почта → владелец → новый; роли), Sso/SsoEvents (события SSO; access.changed → SsoUsers::applyRole, A350; user.updated → SsoUsers::applyProfile, A381), Sso/SsoAvatar (аватар из TSOY ID копией, качает только при новом адресе picture, A380), Sso/SsoReauth (подтверждение через TSOY ID вместо пароля сайта: /sso/login?confirm=1 с max_age=0, 10 минут в сессии sso.reauth_at, A583)  A282–A284
│          Chat/SupportChat (чат поддержки Tajelo: разбор кода вставки, секрет, билет вошедшего, камера для окна)  A603, A605
├─ Support/Media/ImageVariants.php . A566 WebP-копии своих картинок: public/uploads|images/*.jpg|png → public/img/{320|640|960|1440|full}/{путь}.webp (копия тяжелее оригинала не хранится, оригинал не трогается); run(качество, бюджет) — новые/изменённые/пропавшие, справочник storage/app/images.json (w, h, копии и вес); stats(), purge(). Выдачу делает public/.htaccess
├─ Http/Controllers/Admin/ImagesController.php  A567 «Сайт → Картинки»: сводка, «Обработать сейчас» (замок banq:images:run), качество и тумблер, «Удалить копии»
├─ Support/Typograph.php ........... A36 экранная типографика русского текста (только текст между тегами)
├─ helpers.php ...................... settings(), project_years(), rate_format(), plural(), country(), currency_symbol() (A21), percent_format() (A36), img_attrs() (A568)
config/banq.php ..................... версия, путь lock-файла, валюты, сроки
database/migrations/2026_11_26_* .... settings+role, banks, deposit_*, imports, ratings+reviews+review_votes+поля banks (A18)
database/migrations/2026_11_27_003000_create_card_tables  A30 карты, пакеты, платёжные системы (+ PaymentSystemSeeder: 10 систем, 32 уровня)
database/migrations/2026_11_29_008000_create_loans_table  A80 кредиты
database/migrations/2026_11_30_026000_add_author_widget  A262 «От автора» после Hero в настроенной зоне home_top
database/migrations/2027_01_01_010000_rearrange_home_widgets  A617 новая раскладка главной; прежние строки — в зонах «….v1», откат возвращает
database/migrations/2026_11_27_* .... countries + banks.country_id/deposit_insured (A21), api_tokens (A23), поля imports (A22)
lang/ru/validation.php .............. A22 русские сообщения валидации
routes/api.php ...................... A23 /api/v1
database/seeders/BankSeeder.php ..... 18 банков РК с алиасами (черновик, сверить с АРРФР)
resources/
├─ css/app.css ...................... A13 дизайн-система v2 «Bento» (токены, карточки, пилюли, темы); A260 градиент знака TA: --ta-pink/violet/blue/cyan → --grad, --grad-warm, --grad-soft
├─ js/app.js ........................ A04 Alpine: тема, x-count, калькулятор, reveal
├─ js/sheet.js ...................... A39 табличный редактор: класс Grid (виртуальная отрисовка, выделение, правка, буфер TSV, отмена) + Alpine.data('sheet'); A551 отдельный чанк, грузит app.js при x-data="sheet(…)"
├─ css/blog.css ..................... A37 журнал: лента, обложки, статья (.prose-banq), реакции, комментарии, вставки .embed; A177 шапка .jpulse («Свежее»), темы .jtags
├─ js/blog.js ....................... A37 loadMore, share, $store.post (реакции), readProgress, tocSpy
├─ css/lines.css .................... A614–A620 полосы .line-bar, лучшая ставка .best-rate, топ .top-rates, вклады .dep-*, вопрос .ask-*, плитки .card-plate/.bank-tile, шапка .bank-head
├─ js/lines.js, js/line-masks.js .... A614 рисунки линиями: <canvas data-lines="силуэт | t:текст" data-s data-z data-x data-y>; отдельный чанк
├─ js/lightbox.js ................... A52 лайтбокс картинок [data-lightbox] (стрелки, свайпы, Esc, увеличение, миниатюры) + стрелки/точки слайдера галереи; отдельный чанк
├─ js/editor.js ..................... A37 редактор Tiptap (грузится отдельным чанком только на странице [data-post-editor]); A52 узлы gallery (вид, порядок, подписи, «+ Картинки», несколько файлов → галерея) и figureImage (картинка с подписью); A575 меню «/» и «+», панели у выделения/таблицы/картинки (layout() по onTransaction), ссылки с поиском по сайту и якорям (HeadingId), ширина колонок, выравнивание ячеек, YouTube; A576 меню правой кнопки (openMenu/menuGroups/cmDo), блоки выше/ниже/повторить, TextAlign, узлы details/detailsSummary (спойлер), «Структура»; A577 ImageLayout (размер/обтекание), Columns/Column, LinkButton, TextColor и цвет маркера (палитра COLORS), правка HTML-кода
├─ css/editor.css ................... A575 редактор .ed-*: липкая полоса .ed-bar, тулбар, всплывающие .ed-float (.ed-slash, .ed-pop, .ed-bubble, .ed-ctx), сворачиваемые разделы .ed-sec; A576 токены контраста --ed-*, «только текст» на весь экран (.ed-focus), меню правой кнопки .ed-cm, спойлер .ed-details, .ed-outline
└─ views/
   ├─ layouts/ app (витрина), admin, install
   ├─ partials/ head, logo, icon (линейные иконки), theme-toggle, backdrop (пусто в v2)
   ├─ home.blade.php, auth/login, auth/register (A18)
   ├─ banks/ index, show · ratings/ index · reviews/ _item, _form   A18 · A90: reviews/{index,_section,_block,_summary,_badge,_mark}, ratings/people, widgets/reviews, css/reviews.css
   ├─ partials/ gauge, stars, delta   A18
   ├─ account/ _shell (шапка+вкладки), index, reviews, _review-row, favorites, comparisons, settings  A28 · _personal (личные данные + видимость, .vis в app.css)  A213
   ├─ profile/ show (публичный профиль)  A28 · partials/ avatar, fav (кнопка-сердце)  A28
   ├─ deposits/ index (каталог), _results (список, отдаётся и по fetch), _offer (строка), show (карточка), compare  A14
   ├─ install/ welcome, database, site
   ├─ cards/{index,_results,_offer,show,compare}, payment-systems/{index,show}, packages/{index,_card,show}  A33 · cards/_split (вкладки «Физлицам/Бизнесу» × виды, на странице системы и банка) A54
   ├─ partials/plastic (объёмная карта, x-tilt), partials/ps-mark (знак платёжной системы; A54 — загруженный logo / logo_alt)  A33 · partials/tier-badge (значок уровня: загруженный или SVG «мини-карта», металл по ступени) A54
   ├─ partials/country-switch ....... A21 переключатель стран в ленте
   └─ admin/ dashboard, settings/edit, import/{index,preview}, ratings/{index,edit}, reviews/index (A18)
            resource/{index,form,field,aside-bank,aside-deposit} (A24), aside-payment-system (A32), database/index (A34), exchange/{index,report,_rows,show,tokens} (A22 A23), exchange/grid (A39)
            posts/editor (A37: редактор публикации — Tiptap, обложка, связи с каскадом, SEO)
   ├─ blog/ index, show, rss, _card, _cover, _meta, _category, _grid, _reactions, _share, _linked, _comment(s), _about,
   │        embeds/{bank,deposit,card,package,payment_system}  A37 (_about — блок «В журнале» на страницах банка, вклада, карты, пакета, системы)
public/build/ ....................... собранный фронтенд (коммитится: на сервере нет Node)
public/group/tsoy-group.js .......... A480, A504, A546 виджет группы TSOY (кнопка-облако проектов, плашки Created by / Powered by TSOY ID, знаки); источник для всех сайтов группы, подключён в partials/head
public/.htaccess .................... A276 сжатие ответов brotli/gzip силами Apache (nginx панели — gzip off) и Cache-Control на год для /build/assets/
public/uploads/branding/ ............ логотип и фавикон из админки (в git не попадают)
public/flags/{4x3,1x1}/*.svg ........ A46 библиотека флагов flag-icons 7.5 (MIT, LICENSE.txt рядом), 271 код: страны ISO + eu, un, gb-sct…
public/img/ ......................... A566 WebP-копии картинок (banq:images), в git не попадают; удалить папку = сайт отдаёт оригиналы
storage/app/images.json ............. A566 справочник копий: путь → время и размер оригинала, ширина, высота, копии
public/build-prev/ .................. A585 файлы прошлых сборок за двое суток (deploy.sh), в git не попадают; отдаёт .htaccess по адресу /build/assets/…
storage/app/images.php .............. A568 сжатый справочник для страниц (путь → ширина, высота, ширины копий), PHP-массив — держит opcache; пишет banq:images
public/uploads/flags/ ............... A46 свои флаги из админки «Сайт → Флаги» (в git не попадают)
app/Support/Flags.php ............... A46 флаги: url/img/name, forCurrency (USD→us, EUR→eu), свои флаги (настройка flags.custom), проверка загрузки (SVG без скриптов)
app/Support/Reference/CountryCatalog.php ...... A180 справочник стран для автозаполнения (~50: падежи, валюта, пояс, тел. код, регулятор, ЦБ, гарантирование вкладов)
app/Support/Reference/PaymentSystemCatalog.php  A181 справочник платёжных систем для автозаполнения (сидер A30 + Discover, RuPay, Troy, Elo, ArCa, ПРОСТІР, Корти Миллӣ); уровни — из CardTierLadders
app/Support/Reference/CardTierLadders.php  A220 (A223: картинки Visa Infinite — public/images/tiers/) полные линейки уровней всех систем (физлица и бизнес по порядку → level), словарь привилегий, значки и источники Visa/Mastercard; PaymentSystemSeeder::syncTiers() + миграция 2026_11_29_020000 доводят базу без дублей
app/Services/Autofill/SiteProfile.php ......... A182 главная сайта → название, описание, язык, цвет, значок, телефоны, ленты RSS
app/Services/Autofill/BankLookup.php .......... A183 банк: с сайта, из Wikidata (по названию), A243 по рег. номеру/LEI (GLEIF, любая страна); логотипы → public/uploads/banks
app/Support/Reference/CardMaterials.php ....... A246 материалы карт (пластик, металлы, свой) — подсказки админки, отлив нарисованной карты
app/Support/RemoteImage.php ................... A244 картинка по ссылке с чужого сайта → public/uploads/{папка} (поля type=image админки, логотипы)
app/Services/Autofill/FeedFinder.php .......... A184 источник новостей по адресу: поиск ленты, её название, чей сайт (банк/регулятор)
app/Support/Perf/QueryTally.php ...... A290 счёт SQL одного показа (число, время, повтор, запросы к схеме); слушатель QueryExecuted в AppServiceProvider пишет в экземпляр из контейнера
app/Console/Commands/PerfCommand.php  A292 banq:perf {uri*} --runs --top — замер страниц на живых данных; PAGES — ключевые страницы
tests/Feature/PerformanceBudgetTest . A294 бюджет SQL ключевых страниц (файловый кеш, второй показ — с чистыми scoped-сервисами, A555), журнал медленных показов, banq:perf
tests/TestCase.php .................. A293 guardCacheWrites: объект в кеше роняет любой тест
docs/PERFORMANCE.md ................. A295 методология производительности: правила, бюджет, замер, когда расширять сервер
app/Support/CachePruner.php ......... A584 удаление просроченных файлов файлового кеша (banq:cache-prune)
app/Support/SchedulerPulse.php ...... A150 пульс cron (кеш banq.schedule.pulse, раз в минуту): пока жив — ensureFresh новостей/курсов/соцсетей не запускаются из веб-запросов
app/Support/StaffAccess.php ......... A621 роли админки: ROLES, INSIDE, sees() — меню, поиск, обзор; allows() — EnsureAdmin; home()
app/Support/AdminScope.php .......... A46 страна в плашке админки (session admin.country) + страны сотрудника (users.admin_countries): apply/permits/clampCode
resources/views/components/flag  A46/A405 <x-flag>: code|currency, round, c, fallback, tip (компонент — переменные страницы не утекают)
resources/views/components/add-menu  A578 <x-add-menu :admin>: «Добавить» в шапке сайта и админки — щелчок = новая публикация, наведение/касание = меню из Navigation::quickActions (short, group); Alpine addMenu (app.js)
tests/ .............................. Unit: парсер Excel · Feature: установка, админка, импорт, каталог вкладов (A14), банки и рейтинги (A18),
                                       обмен данными + API (A22 A23: DataExchangeTest), ресурсы админки и страны на витрине (A24: AdminResourceTest)
public/uploads/avatars/ ............. A28 фото пользователей (в git не попадают)
public/uploads/blog/wp/ГГГГ/ММ/ ...... A43 файлы, перенесённые с WordPress (в git не попадают)
tests/ .............................. Unit: парсер Excel · Feature: установка, админка, импорт, каталог вкладов (A14), банки и рейтинги (A18), профиль и кабинет (A28), карты (A33: CardCatalogTest; fixtures/cards-demo.json — вымышленные условия; A54: CardAudienceTest), кредиты (A80–A87: LoanCatalogTest; fixtures/loans-demo.json)
routes/console.php .................. A18 команда banq:ratings-snapshot + расписание 03:10; A150 banq:pulse раз в минуту
routes/console.php .................. A373 banq:rate-alerts в 06:30 — письма «Ставки в избранном»; отметка settings.rate_alerts.checked_at
deploy.sh ........................... A11 деплой на BrainyCP; A19: автопоиск PHP, кеши только очищаются (ARTISAN_CACHE=1 — строить); A29: путь SQLite из chroot; A35: DEPLOY_SKIP_PULL; A108: сам ставит планировщик в crontab (BANQ_CRON=0 — нет); A151: composer только при новом composer.lock (vendor/.banq-lock, COMPOSER_FORCE=1), без optimize:clear
deploy/schedule.sh .................. A108 cron раз в минуту → artisan schedule:run (PHP и SQLite chroot как в deploy.sh), лог storage/logs/schedule.log; A152: без dirname/head/wc — cron tsoy в тюрьме jailkit
deploy/banq-deploy .................. A35 принудительная команда ключа выкладки (копия в /usr/local/sbin): бэкап базы, deploy.sh от tsoy, проверка, откат
.github/workflows/deploy.yml ........ A35 автодеплой после зелёных Tests на main (секреты DEPLOY_HOST, DEPLOY_SSH_KEY, DEPLOY_KNOWN_HOSTS; docs/DEPLOY.md)
docs/ .............................. PLAN, REGISTRY, JOURNAL, DESIGN (A17 дизайн-гайд), design/guide.html (A17 живые примеры), API.md (A23)
```

## 2. Граф зависимостей

```
HTTP запрос
  └─ EnsureInstalled ──► Installation::isInstalled() ──► storage/app/installed.json
        ├─ нет → /install → InstallController
        │        ├─ EnvironmentChecker
        │        ├─ DatabaseConfigurator ──► EnvWriter ──► .env
        │        ├─ Artisan migrate ──► все миграции
        │        ├─ Settings::set ──► settings
        │        └─ BankSeeder ──► banks
        └─ да → web routes
              ├─ HomeController ──► Support\Market ──► DepositRate(current) → DepositProduct → Bank
              │                                    └─ DepositType
              ├─ DepositController ──► DepositCatalog ──► DepositProduct(active) + currentRates → Bank(active)
              │     ├─ DepositFilters::fromRequest (URL)      ├─ Income (та же формула в app.js depositIncome)
              │     └─ X-Partial: results → deposits._results └─ config banq.kdif_limits (гарантия КФГД)
              ├─ BankController ──► RatingBoard ──► ObjectiveRating ──► Market (ставки), banks (активы, КФГД, год)
              │     │                         ├─ PeopleRating ──► reviews(approved)
              │     │                         └─ ratings (авторская; прошлые снимки → ▲▼)
              │     ├─ BankDirectory ──► Market
              │     └─ DepositCatalog::search(banks:[slug]) → deposits._offer
              ├─ RatingController ──► RatingBoard, BankDirectory, reviews
              ├─ ReviewController (auth) ──► reviews, review_votes, review_reports; ReviewTargets, ReviewFlags (A90)
              ├─ ReviewController (index, board) ──► ReviewStats ──► reviews(approved, country)  (A90–A92)
              ├─ cards/deposits/packages/payment-systems show ──► reviews/_block ──► ReviewFeed ──► ReviewStats  (A90)
              ├─ Account\AccountController (auth) ──► users, reviews, favorites → DepositCatalog::bestRate, RatingBoard, BankDirectory; saved_comparisons
              ├─ Account\SettingsController ──► users, public/uploads/avatars
              ├─ ProfileController ──► users(is_public), reviews(approved)
              ├─ FavoriteController / ComparisonController (auth) ──► favorites / saved_comparisons (A53: CompareRegistry)
              ├─ CompareController ──► CompareRegistry ──► Types: DepositProduct, Card, ServicePackage+RatingBoard, Bank+RatingBoard+BankDirectory, PaymentSystem+CardCatalog
              ├─ Admin\ReviewController ──► ReviewModerated (если user->wants(...)) ──► mail (MailSetup: админка «Почта», иначе MAIL_*)
              ├─ HomeController ──► RatingBoard::top() (блок рейтинга)
              ├─ layouts.app (View composer в AppServiceProvider) ──► Market::top() → бегущая строка
              ├─ LoginController ──► users
              └─ /admin (auth + EnsureAdmin)
                    ├─ SettingsController ──► Settings ──► settings, public/uploads/branding
                    ├─ BankController ──► banks
                    ├─ RatingController ──► ratings(author), banks(активы…), RatingBoard::snapshot
                    ├─ ReviewController ──► reviews (модерация)
                    └─ ImportController ──► DepositImporter
                                              ├─ DepositSheetParser ──► PhpSpreadsheet, DepositType
                                              └─ Bank::findByIdentifier (code/name/aliases)
                                                   → DepositProduct::firstOrCreate → DepositRate, Import

Все шаблоны ──► settings()/project_years() ──► Support\Settings ──► кеш 'banq.settings' ──► settings
Витрина ──► CountryPrefix (/kz/…, A374) ──► ResolveCountry ──► CurrentCountry ──► countries; country()/currency_symbol() в шаблонах
           Market, DepositCatalog, RatingBoard, BankDirectory, Home ──► Bank::inCountry() (A21)

Обмен данными (A22/A23):
  /admin/exchange (check → apply) ─┐
  /admin/exchange/grid (A39) ──────┤
  php artisan banq:import/export ──┼─► DataExchange ──► Formats (json/ndjson/xml/yaml/csv/tsv/xlsx) ──► пакет {entity: rows}
  /api/v1/import, /export ─────────┘        └─► EntityRegistry ──► Country/Bank/DepositProduct/DepositRate Entity
     (AuthenticateApiToken → api_tokens)          normalize → find (естественный ключ) → persist (дифф) ──► imports
  ResourceController::storeRate ──► DataExchange (новая ставка закрывает старую)
  A31: … ──► PaymentSystem(tiers) → CardTier → Card(networks «СИСТЕМА:уровень») → ServicePackage(cards)
       Entity::relations()/syncRelations() — связи многие-ко-многим, изменения попадают в дифф

Карты (A33): /cards ──► CardController ──► CardCatalog ──► Card::active()->inCountry() + CardFilters + CardScore
  /cards/{slug} ──► CardScore, RatingBoard (рейтинги банка), similar · /cards/compare ◄── $store.cardCompare
  /payment-systems ──► PaymentSystem + tiers + cards страны · /packages ──► ServicePackage::inCountry()
  banks/show, home, account/favorites ──► Card, ServicePackage

Админка (A24, A32): /admin/{countries|banks|deposits|rates|users|cards|packages|payment-systems|card-tiers} ──► ResourceController ──► ResourceRegistry ──► Resource

Журнал (A37): /blog ──► BlogController ──► Post::feed() (published + forCountry) ──► blog/index, _grid (подгрузка X-Partial)
  A177: навигация — только разделы (_sections); рубрики WP не выводятся (адреса работают), теги в шапке; fresh/week — «пульс» шапки
  A132 /blog/{slug} ──► BlogController::entry ──► PostSection::findCached (раздел: лента раздела, рубрики ?c=, у market_news — NewsItem::feed) | публикация ──► show
  Уровни: раздел (post_sections) → рубрика (post_categories, section_id — раздел по умолчанию) → теги; меню — Navigation::item('news')['children'] (A134)
  /blog/{slug} ──► PostRenderer ──► HtmlSanitizer-чистый body + embeds (EmbedCard: 9 видов, строка/карточка, compare 2–4 — A578)
  Админка posts ──► PostResource::saving (санитайзер, обложка, статус) / saved ──► Tag::idsFor, Post::syncLinks
  Связи: postables (post_id, postable_type, postable_id, is_primary). Каскад Post::cascade():
    card → банк, пакеты, платёжные системы, уровни · deposit → банк · package → банк, карты · card_tier → система
  Страницы банка/вклада/карты/пакета/системы ──► Post::about($model) ──► blog/_about; главная ──► 4 последние
```

## 3. Таблицы

| Таблица | Ключевые поля | Кто пишет | Кто читает |
|---|---|---|---|
| `settings` | key (unique), value json, group | Settings::set (установка, админка) | Support\Settings → все шаблоны |
| `users` | + role: admin/editor/moderator/tester/user | установка, (этап 3: регистрация) | Auth, EnsureAdmin |
| `banks` | code (unique), slug, aliases json, brand_color, status, **kind** (BankKind), **is_state**, **features** json (BankFeature) — A200 | BankSeeder, BankController, импорт | Home, админка, импорт |
| `deposit_products` | bank_id, type, **kind** (DepositKind), state_support, insured, name, slug, can_replenish/withdraw, online_opening, min/max_amount, term_min/max, **interest_period / interest_to** (вместо capitalization), **early_withdrawal, early_rate, penalty_days, penalty_fee, early_note** — A200 | импорт (firstOrCreate) | Home, каталог (A14) |
| `deposit_rates` | product_id, currency, term_months, amount_from/to, rate, effective_rate, valid_from, **valid_to (null = текущая)**, source, import_id | импорт | Home, каталог: null в term_months/amount_from = «любой срок/сумма» |
| `imports` | filename, path, rows_*, log json | DepositImporter | админка |
| `banks` (+A18) | assets_bn, capital_bn (млрд ₸), financials_at | админка → Рейтинги → «Оценить» | ObjectiveRating, страница банка |
| `ratings` | bank_id, kind (author/objective/people), score 0–5, breakdown json, votes, verdict, pros/cons json, user_id, **period** (unique bank+kind+period) | Admin\RatingController (author), RatingBoard::snapshot (objective, people) | RatingBoard: текущая авторская, прошлые снимки → ▲▼ |
| `reviews` | user_id, **reviewable_type/id** (A90: bank\|deposit\|card\|loan (A94)\|package\|payment_system, morph map), bank_id? (банк предмета — сам Review::saving), **country_id** (страна банка или витрины для МПС), score 1–5, **criteria** json {критерий: 1–5}, title, body, **pros, cons, recommend** (bool?), **usage** (lt6m\|1y\|3y\|3y+), status pending/approved/rejected, reject_reason, reply, reply_author, helpful, **reports, flags** json, **edited_by_moderator**, moderated_by/at, published_at, ip; unique user+reviewable (A90, было user+bank; deposit_product_id удалён — перенесён в предмет «вклад») | ReviewController, Admin\ReviewController | страницы банка и продуктов, /reviews, /ratings, /ratings/people, виджет, PeopleRating |
| `review_reports` (A90) | review_id + user_id (PK), reason (spam\|offensive\|fake\|personal\|other), note, created_at | ReviewController::report | reviews.reports, админка «Жалобы»; `ratings.reports_to_hide` жалоб → снова на модерацию |
| `review_votes` | review_id + user_id (PK) | ReviewController::vote | счётчик reviews.helpful |
| `countries` (A21) | code ISO (unique), slug, name + name_genitive/locative/en/native, flag (эмодзи — только для текста), **flag_code** (A46: код SVG-флага, пусто — по ISO), currency, currency_symbol, currencies json, locale, timezone, phone_code, regulator json, central_bank json, deposit_guarantee json {short, name, url, limits{savings,term,demand,foreign}}, meta, is_active, sort | миграция (KZ), админка, обмен | CurrentCountry, все витрины, Country::guaranteeLimit |
| `banks` (+A21) | **country_id** (FK, restrict), unique(country_id, code), `is_kdif_member` → **deposit_insured** | админка, обмен | всё, что выше, — по стране |
| `api_tokens` (A23) | name, token_hash sha256 (unique), prefix, abilities json [read, write], last_used_at, last_ip, expires_at, user_id | админка, banq:token | AuthenticateApiToken |
| `imports` (+A22) | api_token_id, format (json/ndjson/xml/yaml/csv/tsv/xlsx/grid/matrix/form; A39), rows_updated включает удалённые (A39), source (admin/cli/api), mode, rows_failed, stats json; kind = список сущностей | DataExchange, DepositImporter | админка (история, журнал), API |
| `users` (+A28) | username (unique, /u/…), avatar (путь в public), city, country_code ISO-2, bio ≤280, is_public, notify json {review_status, review_reply, rate_changes}, last_seen_at | регистрация (username — хук creating), кабинет → настройки | шапка, кабинет, профиль, отзывы |
| `users` (+A208) | **given_name, family_name, middle_name, birthdate, gender (female\|male), phone_number (E.164), phone_verified_at, website, locale, zoneinfo** — имена = claims OIDC; **privacy** json {full_name, birthdate (age\|birthday\|full\|private), gender, location, phone, website: public\|members\|private}; **claim_sources** json {колонка: провайдер} — поля от провайдера входа (только чтение в кабинете), claims_synced_at. В toArray скрыты phone_number, birthdate, claim_sources | кабинет → «Личные данные» (A213), админка → Пользователи (A215), OidcClaims::apply (A211, будущий TSOY ID) | /u/{username} (ProfileFields::facts, A214), кабинет |
| `sso_sessions` (A281) | session_id (PK), user_id (FK cascade), subject, sid, revoked_at | SsoController::callback, SsoEvents (revoked_at) | middleware SsoSession — выкидывает отозванную сессию |
| `users` (+A281) | email NULL (люди из SSO без почты), disabled_at, disabled_reason (user.blocked\|user.deleted\|access.revoked) | SsoEvents, SsoUsers::sync (снимает) | SsoSession, LoginController |
| `user_identities` (A209) | user_id (FK cascade), provider (`tsoy-id`), subject (claim sub), email, claims json (скрыт), last_login_at; unique(provider, subject), unique(user_id, provider) | OidcClaims::apply | User::identities(), админка (метка «TSOY ID») |
| `users` (+A46) | **admin_countries** json — id стран сотрудника (null — все); ставит только админ без ограничений | админка → Пользователи | AdminScope: списки, правка, выгрузки, таблица, импорт по умолчанию |
| `favorites` | user_id, favoritable_type (`deposit`\|`bank`\|`card` A30\|`loan` A85), favoritable_id; unique тройка | FavoriteController | кабинет, кнопки-сердца (User::hasFavorite) |
| `payment_systems` (A30) | code (unique), slug, name, short_name, aliases json, scope international/regional/national, home_country, countries json, color, color_2, logo, logo_alt (A54: второй вариант знака), website, founded_year, headquarters, wallets json, description, meta, is_active, sort | миграция (сидер), админка, обмен | /payment-systems, карты |
| `card_tiers` (A30) | payment_system_id, code, slug (unique), name, level (A220: место в линейке системы, у бизнеса своя; без потолка), segment, description, privileges json, badge (A54: свой значок), badge_text (A54: подпись, «MIR Privilege»), meta (A54: tone — металл значка; A220: source — страница уровня на сайте системы); unique(payment_system_id, code) | сидер, админка, обмен | карточка карты, страница системы |
| `cards` (A30) | bank_id, kind (CardKind), audience (A54: CardAudience personal/business, индекс), name, slug, segment (без business — с A54 это audience), format, currencies, issue/annual/monthly fee, fee_note, cashback_max/base/note, balance_rate, credit_limit_max, grace_days, credit_rate(_effective), min_payment, cash_fee, free_cash_limit, transfer_fee, online_opening, delivery, validity_years, age_from, features json, color, color_2, image, description, conditions json, source_url, is_active, sort | админка, обмен | /cards, банк, главная, избранное |
| `card_networks` (A30) | card_id, payment_system_id, card_tier_id nullable | CardEntity (networks), CardResource (флажки) | Card::networks() |
| `loans` (A80) | bank_id, kind (LoanKind), audience (personal/business, индекс), name, slug (unique), currencies json, amount_min/max, term_min/max (мес.), rate_from/to, effective_rate_from/to (ГЭСВ), issue_fee (%), fee_note, down_payment (%), collateral (none/optional/required), collateral_note, guarantor, income_proof, age_from/to, repayment (annuity/differentiated/both), early_repayment, insurance, decision_time, online, program, features json, description, conditions json, color, source_url, is_active, sort | админка, обмен | /loans, банк, главная, избранное, сравнение, журнал |
| `service_packages` (A30) + `card_service_package` | bank_id, name, slug, segment, monthly/annual fee, fee_note, perks json, conditions, description, color, source_url, is_active, sort | админка, обмен | /packages, карточка карты, банк |
| `saved_comparisons` | user_id, type (A53: deposits·cards·packages·banks·payment-systems; A86: loans), title, product_ids json, amount, term_months | ComparisonController (≤30 на пользователя) | кабинет → Сравнения |
| `currency_rates` (A40) | country_id, currency ISO, name, nominal (курс за N единиц), rate, change (к прошлому курсу по источнику), date, source (nbrk/cbu/cbr); unique(country_id, currency, date) | CurrencyRates::sync (cron `banq:fx-sync`, заход посетителя, админка) | карточка курсов, лента, админка → Курсы валют |
| `macro_rates` (A310) | country_id, indicator (key_rate/inflation/inflation_target), value %, date (ставка — с даты; инфляция — 1-е число месяца), monthly, source (cbr/nbrk/manual), note; unique(country_id, indicator, date) | MacroIndicators::sync (cron `banq:macro-sync`), админка → Ставка и инфляция | плитка «Больших цифр», виджет `macro`, лента |
| `data_changes` (A331) | entity (ключ обмена: cards/service_packages/loans/deposit_rates), record_id, field, old_value/new_value (JSON), source (grid/file/api/cli/form), user_id?, import_id?, created_at; индексы (entity, record_id, created_at), (entity, created_at) | ChangeLog::record — движок обмена (только `updated`, не dry-run), форма записи | Тарифы: отметки ячеек за 30 дней, панель «История»; карточка записи — «Правки» (A334) |
| `post_sections` (A130) | slug (unique, /blog/{slug}), name, tagline, description, icon, color, kind (формат новых), market_news, in_nav, is_active, sort; сидер: news, reviews, analytics, guides, opinion, tech, life | миграция, Разделы журнала, обмен | лента и вкладки журнала, меню, виджеты главной |
| `post_categories` (A37) | slug, name, description, color, icon, is_active, sort (сидер: news, analytics, reviews, guides, opinion); **section_id** (A130, без внешнего ключа — раздел по умолчанию) | миграция, админка, обмен | лента, рубрики |
| `posts` (A37) | country_id?, category_id?, **section_id?** (A130, без внешнего ключа), author_id?, kind (article/news/review/guide/analytics), status draft/published, published_at (в будущем — отложено), title, slug, lead, body (HTML после санитайзера), cover, cover_alt, cover_caption, reading_minutes, is_featured (один), allow_comments, **layout** (A59: null — авто: широкая при таблице 4+ колонок, standard, wide, full — `Post::LAYOUTS`, `resolvedLayout()`), views, seo_title, seo_description, source_name, source_url, meta | редактор, обмен | /blog, главная, страницы продуктов |
| `posts` + A42 | **type** post/page, **in_feed** (страница в ленте), **nav** aside/footer/null, **nav_sort**; meta.wp_key / meta.wp — откуда перенесено (A43) | PageResource, WpImporter | Post — глобальный скоуп `type` (публикации + страницы in_feed), Page — только страницы; /{slug} |
| `redirects` (A42) | from_path (нормализованный, кириллица как есть), from_hash (sha256, уникальный), to_url, status 301/302, source wp/manual, note, hits, last_hit_at | RedirectResource, WpImporter | PageController (fallback), 404 на маршрутах, /?p= на главной |
| `tags`, `post_tag` (A37) | slug, name · post_id + tag_id | Tag::idsFor (редактор, обмен) | /blog/tag/{slug} |
| `postables` (A37) | post_id, postable_type (morph: bank, deposit, card, package, payment_system, card_tier; A87: loan), postable_id, **is_primary** (выбрано автором; false — добавлено каскадом) | Post::syncLinks | Post::about(), блок «О ком материал» |
| `post_reactions` (A37) | post_id, user_id, kind (like/fire/think/money); unique тройка | BlogController::react | реакции |
| `code_snippets` (A50) | name, provider gtag/gtm/metrika/adsense/custom, tracking_id (проверяется по CodeSnippet::ID_PATTERNS), code (custom), placement head/body_start/body_end, countries json, skip_staff, is_active, sort | Коды и счётчики (admin); миграция из `site.counters` | Snippets → layouts/app, /ads.txt |
| `ad_slots` (A51) | key (unique, стоит в шаблоне), name, description, formats json (image/native/html), width/height, m_width/m_height (пропорции резерва), fallback_code (код сети, только admin), is_active, sort; сидер: home-wide, sidebar, feed-native, article-inline | Реклама → Места | AdServer::pick, ads/slot |
| `ad_campaigns` (A51) | name, advertiser, is_active, starts_at, ends_at, countries json, slots json, priority 1–10, freq_cap (в день на посетителя), max_impressions, max_clicks, impressions, clicks, notes | Реклама → Кампании; счётчики — AdServer::record | AdServer::pool (кеш 2 мин) |
| `ad_creatives` (A51) | campaign_id (cascade), type native/image/html, name, title, body, cta, image, image_mobile, alt, url, sponsor, disclosure, html, weight, is_active, impressions, clicks | Реклама → Объявления | ads/slot |
| `ad_stats` (A51) | date, campaign_id, creative_id, slot, impressions, clicks; unique(date, creative_id, slot) | AdServer::record (POST /ads/e, /ads/c) | /admin/ads, кампания, место |
| `comments` (A37) | post_id, user_id, parent_id (один уровень ответов), body, status approved/pending/hidden, ip | BlogController::comment, админка | статья, модерация |
| `news_sources` (A100) | country_id?, bank_id? (пресс-центр банка), name, kind rss/html, category regulator/bank/media/exchange/other, url, site_url, language, config json (html: item/title/link/date/summary/image), include_words, exclude_words, is_active, auto_publish (A232: вслед за режимом), **publish_mode** smart/auto/review (A230), respect_robots, interval_minutes, max_age_days, terms_note, etag, last_modified, last_fetched_at, last_status ok/not_modified/error/blocked, last_error, last_new, fails, sort | админка → Контент → Источники новостей; миграция A105 (4 ленты KZ) | NewsCollector |
| `news_items` (A100) | news_source_id, country_id?, guid_hash (unique с источником), title_hash (склейка между источниками за 3 дня), url, title, summary (≤360, без HTML), image_url, author, published_at, status pending/published/rejected, is_pinned, moderated_by/at, post_id (черновик в журнале), clicks, **topic_score, flags json, theme** (A230, A233: legal/fraud/collapse/politics/rumor/borderline; рубрика) | NewsCollector, админка → Новости рынка | виджет market_news, /news, «Новости банка», МПС |
| `news_item_links` (A100) | news_item_id, linkable_type (morph map: bank, payment_system…), linkable_id, is_auto | EntityLinker, NewsItemResource | NewsItem::about() |
| `harvest_sources` (A103) | country_id?, bank_id?, name, kind bundle/table/file, url (адрес или путь в database/data), entity (для table), config json (selector, columns, constants, percent, skip_empty, format), frequency manual/daily/weekly, is_active, respect_robots, terms_note, last_run_at, last_status, last_error | админка → Данные → Источники данных | HarvestManager::run (cron `banq:harvest`, кнопка) |
| `harvests` (A103) | harvest_source_id?, country_id?, title, status pending/applied/rejected/failed, bundle (JSON пакета обмена), bundle_hash, report json (dry-run: totals, stats, rows с изменениями ≤800), source_urls json, note, reviewed_by/at, import_id | HarvestManager::queue, `banq:harvest --file`, админка (загрузка) | админка → Данные → Сбор данных |
| `author_ratings` (A300) | title, slug, subject (AuthorSubjects: bank/deposit/card/loan/package/payment_system/perk), country_id? (пусто — все страны), lead, method, criteria json [{key,label,weight 1–10,hint}], scale 5/10/100, status draft/published, published_at, is_featured, sort | Админка → Каталог → Авторские рейтинги; миграция — черновик «Цифровизация банков» | /ratings, /ratings/author, блок «В авторских рейтингах» |
| `author_rating_entries` (A300) | author_rating_id (cascade), rateable_type/id (morph), scores json {критерий: балл}, total (взвешенное среднее заполненных), verdict, pros, cons | AuthorRatingController::saveScores (таблица целиком) | AuthorRating::ranked(), AuthorPlaces |
| `perks` (A305) | kind lounge/insurance/fast_track/concierge/other, name, slug, provider, website, logo, summary, description, highlights json, country_id?, is_active, sort | Админка → Каталог → Плюшки (справочник PerkCatalog) | /perks, связи публикаций (`perk`) |
| `perk_links` (A305) | perk_id (cascade), linkable_type (card/package/card_tier/payment_system/bank), linkable_id, terms, visits?, is_unlimited; unique | PerkLinksController (форма «Где есть» справа от плюшки) | PerkFinder::forModel/holders |
| `widgets` (A60) | area (header/sidebar/home_top/home_main/home_aside/home_bottom A617/blog_aside A178; «….v1» — отложенная прежняя главная), type, title?, settings json (поля вида), sort, is_active, country_id? (пусто — все страны) | WidgetController (сохраняет зону целиком) | WidgetRegistry::for — нет строк в зоне → набор по умолчанию |

## 4. Переменные окружения (.env)

| Переменная | Кто задаёт | Значение по умолчанию |
|---|---|---|
| `APP_KEY` | EnsureInstalled (автоматически при первом запросе) | — |
| `APP_NAME`, `APP_ENV=production`, `APP_DEBUG=false` | мастер установки (шаг 3) | из .env.example |
| `APP_URL` | мастер установки (шаг 2) | http://localhost |
| `APP_TIMEZONE` | вручную | Asia/Almaty |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_PREFIX` | мастер установки (шаг 2); A34: админка → База данных (копии прежнего .env — `storage/app/env-backups`) | sqlite |
| `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync` | .env.example | — до установки БД нет, поэтому file |
| `SSO_ISSUER` | вручную (A280) | https://id.tsoy.my |
| `SSO_LOCAL_LOGIN` | вручную (A280): `false` — формы пароля и регистрации нет, только TSOY ID, и аварийного `/login/staff` тоже (A393). Потолок для тумблера `sso.local_form`. Пока SSO не подключён, пароль работает всегда | true |
| `DB_ENGINE` | вручную (необязательно) | InnoDB (A20: MyISAM на BrainyCP не вмещает ключи) |
| `BANQ_INSTALL_LOCK` | тесты | storage/app/installed.json |
| `BANQ_TYPOGRAPH` | phpunit.xml (`false`), вручную | true — A36 middleware типографики включён |
| `BANQ_PAGE_CACHE_TTL` | .env, phpunit.xml (`0`) | 120 — A563 кеш готовых страниц для гостей, секунд; 0 — выключен |
| `BANQ_FX_AUTO_REFRESH` | .env (A40) | `true` — обновлять курсы при первом заходе за день; в тестах `false` |
| `BANQ_SOCIAL_AUTO_REFRESH` | .env (A55) | `true` — счётчики соцсетей старше 12 ч обновляются после ответа посетителю; в тестах `false` |
| `BANQ_YOUTUBE_API_KEY`, `BANQ_TELEGRAM_BOT_TOKEN`, `BANQ_VK_SERVICE_TOKEN` | .env (A55), необязательно | пусто; ключи из админки («Автор и соцсети») важнее |
| `BANQ_CRAWL_UA`, `BANQ_CRAWL_DELAY` | .env (A100), необязательно | `BanqBot/1.0 (+APP_URL/bot)`, 1.5 с между запросами к одному сайту |
| `BANQ_NEWS_AUTO_REFRESH` | .env (A100) | `true` — без cron «созревшие» источники новостей собираются после ответа посетителю (не чаще 15 мин, 4 за раз); в тестах не срабатывает |
| `PHP_BIN`, `COMPOSER_BIN`, `ARTISAN_CACHE`, `DEPLOY_SKIP_PULL`, `BANQ_CRON` | окружение при запуске `deploy.sh` (не .env) | автопоиск PHP; `ARTISAN_CACHE=0` (A19); `DEPLOY_SKIP_PULL=0` (A35: автодеплой сам ставит коммит); `BANQ_CRON=1` (A108: строка планировщика в crontab) |

## 5. Настройки сайта (таблица settings)

| Ключ | Где меняется | Где используется |
|---|---|---|
| `site.name` | установка, админка | `<title>`, логотип, копирайт |
| `site.tagline`, `site.description` | установка, админка (A64: описание по умолчанию без «депозитов Казахстана») | герой, meta description, подвал (A56: по умолчанию «Всё о банках, про банки и иже с ними», миграция `005600` меняет только старый слоган; A185: миграция `018500` убирает «Казахстан» из первых значений по умолчанию) |
| `site.footer_slogan` | админка «Сайт → Настройки» → «Слоган в подвале» (A186) | подвал `layouts/app`; пусто — `site.tagline` |
| `group.config` {projects[{id, mark, name, url, ru, en}], author_url, id_url, texts{ru,en}{group,id,author}}, `group.updated_at` | админка «Сайт → Группа TSOY» (A503) | `App\Support\Group\GroupConfig` → `GET /group/config.json` (CORS *, без кук) → `tsoy-group.js` 1.5.3 на всех сайтах группы (A546: кнопка и облако одеты под проект `here`, форма — переменные `--tsoy-group-*`, `--tsoy-font`; копии сайтов сами берут свежий файл с tsoy.in, их копия — запасная) |
| `chat.on`, `chat.src`, `chat.key`, `chat.color`, `chat.secret` (Crypt) | админка «Сайт → Чат поддержки» (A603) | `App\Support\Chat\SupportChat` → `partials/support-chat` в `layouts/app`, билет `chat.ticket` |
| `images.webp` (bool, true), `images.quality` (60–90, 80) | админка «Сайт → Картинки» (A567) | `banq:images`, кнопка «Обработать сейчас»; новое качество — копии пересобираются |
| `mail.provider` (resend\|brevo\|smtp\|пусто = .env), `mail.key` (Crypt), `mail.login`, `mail.host`, `mail.port`, `mail.from_address`, `mail.from_name` | админка «Сайт → Почта» (A461) | `App\Support\Mail\MailSetup::apply()` при первом обращении к почте (A460) |
| `sso.client_id`, `sso.client_secret` (Crypt), `sso.app_name`, `sso.owner` {sub, login, email, name} | админка «Сайт → Вход через TSOY ID» (A288): ссылка установки или вручную | SsoConfig |
| `sso.local_form` (bool, true) | тумблер «Своя форма входа и регистрации» там же (A392); false — кнопки ведут сразу в SSO | SsoConfig::localLogin, `login_url()`, `register_url()` |
| `site.logo`, `site.favicon` | админка (загрузка) | partials/logo, partials/head |
| `site.founded_year` | установка, админка | `project_years()` → «2026» или «2024–2026» |
| `site.copyright`, `site.footer_text` | админка | подвал |
| `site.contact_email` | админка | подвал |
| ~~`site.counters`~~ | A50: перенесено в `code_snippets` | — |
| `theme.default` | админка | `data-theme` на `<html>` |
| `country.default` | админка → Настройки (A21) | CurrentCountry: страна нового посетителя (slug, по умолчанию первая по sort) |
| `ticker.enabled`, `ticker.sources` (порядок ключей из `banq.ticker.sources`), `ticker.text`, `ticker.speed` 1–10 | админка → Бегущая строка (A40) | Ticker → partials/ticker в шапке |
| `fx.currencies` {"KZ": ["USD","EUR","RUB","CNY"]}, `fx.home_card` | админка → Курсы валют (A40) | CurrencyRates::codes(), карточка на главной |
| `ads.enabled`, `ads.max_per_page` (3), `ads.feed_position` (6), `ads.label` («Реклама»), `ads.hide_for_staff` | админка → Реклама → Обзор и настройки (A51) | AdServer::pick, blog/_grid, ads/slot |
| `ads.txt` | там же, только admin (A50) | `/ads.txt` + строки AdSense из code_snippets |
| `flags.custom` {код: {name?, url?}} | админка → Сайт → Флаги (A46) | Flags::url/name — свой флаг поверх библиотечного или новый код |
| `blog.premoderation` | админка → Настройки → Журнал (A37) | новые комментарии читателей — на модерацию (pending) |
| `beta.enabled`, `beta.label`, `beta.text` | админка → Сайт → Основное → «Плашка beta» (A140, PR #42) | плашка у логотипа в шапке и выезжающем меню (`partials/beta-badge`, стили `.beta*` в `shell.css`); подсказка по наведению/тапу |
| `author.user_id`, `author.headline`, `author.slogan`, `author.about` | админка → Сайт → Автор и соцсети (A55) | Founder, страница /author, подпись в статье |
| `social.enabled`, `social.networks` [{network, url, label, followers (ручное), visible}] | там же (A55); по умолчанию — 6 сетей из шапки tsoy.in | SocialStats → /author, подвал |
| `social.counts` {network: {count, at, source, error}}, `social.refreshed_at` | SocialStats::refresh (A55: cron 04:20, кнопка, заход посетителя) | число подписчиков с API |
| `social.keys` {youtube, telegram, vk} | админка (A55), в HTML не выводятся | SocialStats::key() → иначе config banq.social.keys |
| `donate.enabled`, `donate.title`, `donate.text`, `donate.items` [{label, currency, url, details, note}] | админка (A55); по умолчанию Т-Банк RUB и ForteBank KZT | partials/donate: /author#donate, сайдбар статьи основателя, подвал |

## 6. Маршруты

| Метод | URL | Имя | Доступ |
|---|---|---|---|
| GET | `/` | home | все (после установки) |
| GET/POST | `/sso/login` (`?link=1` — привязка из кабинета, `?to=`) | sso.login | все (A285); `X-Requested-With: sso.js` → JSON {authorize_url}; POST от окна входа: `to` или `back` (A601) |
| GET | `/sso/callback` | sso.callback | все (A285) |
| POST | `/sso/backchannel` | sso.backchannel | сервер SSO (event_token RS256), без CSRF (A285) |
| GET | `/sso/install`, `/sso/install.php?ticket=` | — | admin → админка «Вход через TSOY ID» с билетом |
| GET/PUT, POST, DELETE | `/admin/images`, `PUT /admin/images`, `POST /admin/images/run`, `DELETE /admin/images` | admin.images.* | только role=admin (A567) |
| GET/PUT, POST | `/admin/mail`, `PUT /admin/mail`, `POST /admin/mail/test` | admin.mail.* | только role=admin; тестовое письмо `App\Mail\TestMessage` (A461) |
| GET/PUT, POST | `/admin/sso`, `/admin/sso/install`, `/admin/sso/check`, `PUT /admin/sso/local` (A392) | admin.sso.* | только role=admin (A288) |
| GET/PUT | `/admin/chat` | admin.chat.* | только role=admin (A603) |
| GET | `/chat/ticket` | chat.ticket | все: вошедшему через TSOY ID JSON `{ticket}` (JWT HS256, 5 минут), остальным 204; спрашивает окно чата при открытии (A603) |
| GET/POST | `/login/staff` | login.staff | гости; только сотрудники, когда своя форма выключена (A393) |
| GET | `/.well-known/sso-portal.json` | статика | манифест портала для SSO (A280) |
| GET | `/deposits` | deposits.index | все. Фильтры: `type[]` `currency` `term` `amount` `bank[]` (slug) `replenish` `withdraw` `online` `q` `sort`=rate\|effective\|income\|bank; заголовок `X-Partial: results` → только список |
| GET | `/deposits/compare?ids=1,2,3` | deposits.compare | все; до 4 вкладов, учитывает `amount`/`term` |
| GET | `/compare`, `/compare/{type}?ids=` | compare.index, compare.show | все (A53); type ∈ CompareRegistry::TYPES, deposits/cards → редирект на свои страницы |
| GET | `/compare/{type}/pick?q=&ids=` | compare.pick | все (A441), throttle 120/мин; JSON `items` [id, code, color, name, title, sub] — открытые на витрине записи страны без выбранных |
| GET | `/deposits/{slug}` | deposits.show | все; 404 для неактивного вклада/банка |
| GET | `/banks` | banks.index | все; `q` (имя/код/алиас), `sort`=objective\|people\|rate\|name (A18) |
| GET | `/banks/{slug}` | banks.show | все; 404 для неактивного банка; `reviews=helpful`, `p` — страница отзывов (A18) |
| GET | `/ratings` | ratings | все; `by`=author\|objective\|people (A18) |
| GET | `/search?q=&type=` | search | все; throttle 60/мин (A271); type ∈ SiteSearch::TYPES — один раздел до 60 записей; noindex |
| GET | `/search/suggest?q=` | search.suggest | все; throttle 120/мин; JSON окна поиска: группы по 4 записи, `swapped` — запрос в другой раскладке (A271) |
| GET | `/changelog` | changelog | все (A110): «Что нового», выпуски из `changelog/*.md` |
| POST | `/reviews/{review}/vote` | reviews.vote | вошедшие; throttle 30/мин (A18) |
| GET | `/reviews?type=&score=&sort=helpful` | reviews.index | все; лента отзывов страны (A90) |
| GET | `/ratings/people/{type?}` (bank\|deposit\|card\|loan\|package\|payment_system) | ratings.people | все; народный рейтинг вида (A92) |
| POST | `/reviews/{type}/{slug}` | reviews.save | вошедшие; throttle 6/мин; отзыв о любом предмете (A90; старый `/banks/{slug}/reviews` убран в A366) |
| POST | `/reviews/{review}/report` (reason, note) | reviews.report | вошедшие; throttle 10/мин; одна жалоба от человека (A90) |
| GET/POST | `/register` | register | гости; throttle 5/мин (A18) |
| GET | `/account`, `/account/{reviews,favorites,comparisons,settings}` | account.* | вошедшие (A28); `reviews?status=` |
| PUT | `/account/settings/personal` | account.settings.personal | вошедшие; throttle 20/мин; поля от провайдера входа не меняются (A213) |
| PUT | `/account/settings/{profile,email,password,notifications}`, DELETE `/account/settings/avatar`, DELETE `/account` | account.settings.*, account.destroy | вошедшие; почта/пароль — throttle 6/мин, удаление — 3/мин, админа удалить нельзя (A28) |
| GET | `/u/{username}` | profile.show | все, если профиль открыт; владелец и сотрудники — всегда (A28) |
| POST | `/favorites` (type, id) | favorites.toggle | вошедшие; JSON при Accept: application/json (A28) |
| POST, PUT, DELETE | `/comparisons`, `/comparisons/{comparison}` | comparisons.* | вошедшие, только свои (A28) |
| GET/POST | `/install`, `/install/database`, `/install/database/test`, `/install/site` | install.* | только до установки |
| GET/POST | `/login`, POST `/logout` | login, logout | гости / вошедшие |
| GET | `/news` | news.index | все (A102); `type` (категория источника), `theme` (рубрика, A233), `bank` (slug) |
| GET | `/news/go/{item}` | news.go | все; только опубликованные, счётчик переходов, редирект на оригинал; throttle 120/мин |
| GET | `/bot` | bot | все (A100): страница о сборщике BanqBot (ссылка в User-Agent) |
| CRUD | `/admin/news`, `/admin/news-sources`, `/admin/harvest-sources` | admin.resource.* | admin, editor (A101, A104) |
| POST | `/admin/news-sources/run-all` (A106, все источники сразу, итог по каждому) · `/admin/news-sources/{source}/run`, `/preview` · `/admin/news/{item}/moderate`, `/draft` | admin.news.* | admin, editor; страна сотрудника (A101) |
| GET/POST | `/admin/harvest`, `/admin/harvest/{id}`, `/{id}/apply`, `/{id}/reject`, `/sources/{source}/run`, `/upload`, `/apply-all` (A349) | admin.harvest.* | admin, editor; страна сотрудника (A104); у источников массовое «Собрать» (A349) |
| GET | `/admin` | admin.dashboard | admin, editor |
| GET/PUT | `/admin/settings` | admin.settings.* | admin, editor |
| GET/POST | `/admin/import`, `/admin/import/preview` | admin.import.* | admin, editor |
| GET, POST, GET/PUT | `/admin/ratings`, `/admin/ratings/snapshot`, `/admin/ratings/{bank}/edit` | admin.ratings.* | admin, editor (A18) |
| GET, PUT, DELETE | `/admin/reviews?status=pending\|reported\|approved\|rejected&type=&flagged=1&q=`, `/admin/reviews/{review}` (action=approve\|reject\|reply\|edit\|clear_reports) | admin.reviews.* | admin, editor (A18; A93 — страна из плашки, чужая страна — 404) |
| POST | `/admin/reviews/bulk` (ids[], action=approve\|reject\|delete, reject_reason) | admin.reviews.bulk | admin, editor (A93) |
| любой | все публичные страницы `?country=kz` | — | A21: выбрать страну (запоминается в cookie `banq_country`) |
| GET, GET, POST, POST, GET, PUT, DELETE | `/admin/{key}`, `/{key}/create`, `/{key}`, `/{key}/bulk`, `/{key}/{id}/edit`, `/{key}/{id}` — key: countries\|banks\|deposits\|rates\|users\|cards\|packages\|payment-systems\|card-tiers (A32)\|loans (A83) | admin.resource.* | admin, editor; users — только admin (A24). Список: `q`, фильтры ресурса, `sort`, `dir`, `per` |
| GET | `/admin/search?q=` | admin.search | JSON для ⌘K (A24): записи всех ресурсов, доступных роли (A70); разделы и действия — на клиенте |
| GET, POST, POST, POST | `/admin/database`, `/database/test`, `/database/switch`, `/database/restore` | admin.database.* | только admin (A34); switch/restore — throttle 5/мин, switch требует `confirm` |
| POST, GET | `/admin/database/backup`, `/database/backup/{file}` | admin.database.backup(.download) | только admin (A588): сделать копию (4/мин), скачать |
| GET, POST, POST, GET, GET, GET, GET | `/admin/exchange?tab=`, `/exchange/check`, `/exchange/apply`, `/exchange/export`, `/exchange/schema`, `/exchange/template/{entity}/{format}`, `/exchange/history/{import}` | admin.exchange.* | admin, editor (A22) |
| GET, POST, DELETE | `/admin/exchange/tokens`, `/exchange/tokens/{token}` | admin.exchange.tokens* | выпуск/отзыв — только admin (A23) |
| GET | `/api/v1/schema`, `/api/v1/export`, `/api/v1/imports`, `/api/v1/imports/{id}`, `/api/v1/{entity}` | api.* | токен с правом read (A23), throttle 120/мин |
| POST | `/api/v1/import` | api.import | токен с правом write (A23); `allow_delete=1` — ещё право delete (A39) |
| GET | `/api/v1`, `/api/v1/openapi.json` | api.about, api.openapi | без токена: руководство для агентов и OpenAPI 3.1 (A39) |
| POST, DELETE | `/api/v1/{entity}` | api.entity.upsert, api.entity.destroy | write; DELETE — ещё право delete (A39) |
| GET, GET, GET, POST | `/admin/exchange/grid`, `/exchange/grid/{entity}`, `/exchange/grid/{entity}/rows`, `/exchange/grid/{entity}` | admin.exchange.grid* | admin, editor — табличный редактор (A39) |
| GET ×4 | `/admin/tariffs`, `/tariffs/{kind}` (cards·packages·deposits·loans), `/tariffs/{kind}/rows`, `/tariffs/{kind}/history/{id}` | admin.tariffs.* | admin, editor — тарифы таблицей (A330, A331); запись — `admin.exchange.grid.save` |
| GET | `/cards?audience=&kind=&system=&bank=&currency=&segment=&feat[]=&free=&sort=` (A54: audience по умолчанию personal, `business`, `all`), `/cards/compare?ids=`, `/cards/{card:slug}?from=ps:{slug}|bank` (A54: хлебные крошки назад) | cards.index, cards.compare, cards.show | все (A33); список — частичный ответ при `X-Requested-With` |
| GET | `/loans?audience=&kind[]=&bank[]=&feature[]=&currency=&amount=&term=&nocollateral=&noincome=&online=&program=&sort=&q=` (audience по умолчанию personal, `business`, `all`), `/loans/{loan:slug}?amount=&term=&from=bank` | loans.index, loans.show | все (A84); список — частичный ответ при `X-Partial: results`; сравнение — `/compare/loans?ids=&amount=&term=` (A86) |
| GET | `/payment-systems`, `/payment-systems/{system:slug}` | payment-systems.* | все (A33) |
| GET | `/packages`, `/packages/{package:slug}` | packages.* | все (A33) |
| GET, PUT | `/admin/ticker` | admin.ticker.* | admin, editor (A40) |
| GET, POST, DELETE | `/admin/macro`, `/admin/macro/{country}`, `/admin/macro/{country}/sync`, `/admin/macro/value/{rate}` | admin.macro.* | admin, editor (A316) |
| GET | `/admin/changelog` | admin.changelog | admin, editor (A110): версия, коммит и время выкладки, все выпуски |
| GET, PUT, POST | `/admin/currency`, `/admin/currency/{country}/sync` (`days=30` — история) | admin.currency.* | admin, editor (A40); sync — throttle 10/мин |
| GET, POST, POST, GET, POST | `/admin/wordpress`, `/wordpress/scan`, `/wordpress/step`, `/wordpress/report`, `/wordpress/reset` | admin.wordpress.* | только admin (A43); scan — throttle 10/мин |
| POST | `/admin/wordpress/fill` (`mirror`) | admin.wordpress.fill | только admin (A52): шаг «дотянуть пропавшие картинки с копии», throttle 120/мин |
| POST | `/admin/wordpress/covers` (`mirror?`, `first_image?`) | admin.wordpress.covers | только admin (A250): шаг «вернуть обложки», throttle 120/мин |
| GET | `/sitemap.xml`, `/robots.txt` | sitemap, robots | все (A251) |
| GET, POST, POST | `/admin/blog/broken-images`, `/{post}/upload` (`src`, `file`), `/{post}/fetch` (`src`) | admin.broken-images.* | admin, editor (A253) |
| POST | `/ads/e` ({v: [метки], h: метка}) | ads.event | все; без CSRF (метки HMAC), throttle 120/мин (A51) |
| GET | `/ads/c/{метка}` | ads.click | все; 302 на адрес объявления, throttle 60/мин (A51) |
| GET | `/ads.txt` | ads.txt | все (A50) |
| GET, PUT | `/admin/ads` | admin.ads.* | admin, editor (ads.txt — только admin) (A51) |
| CRUD | `/admin/{ad-campaigns,ad-creatives,ad-slots}`, `/admin/code-snippets` | admin.resource.* | admin, editor; HTML-объявления и код сети — только admin; code-snippets — только admin (A50 A51) |
| POST | `/admin/country` (country=id\|пусто, _back) | admin.country | admin, editor (A46): страна в плашке админки |
| GET, POST, DELETE | `/admin/flags`, `/admin/flags/{code}` | admin.flags.* | admin, editor (A46): библиотека флагов, свой флаг (throttle 30/мин), вернуть библиотечный |
| ANY | fallback `/{slug}` и любой несуществующий адрес | page.fallback | A42: страница → редирект → 404 |
| GET | `/blog?q=&kind=`, `/blog/c/{category:slug}`, `/blog/tag/{tag:slug}`, `/blog/rss.xml`, `/blog/{post}` | blog.index, blog.category, blog.tag, blog.rss, blog.show | все (A37); черновик — только сотрудникам; лента — частичный ответ при `X-Partial: posts`. A132: `/blog/{post}` — сначала раздел журнала (`/blog/reviews?c=рубрика&q=`), иначе публикация |
| POST, POST, DELETE | `/blog/{post}/react`, `/blog/{post}/comments`, `/blog/comments/{comment}` | blog.react, blog.comment, blog.comments.destroy | вошедшие (A37); лимиты `blog-reactions` 60/мин, `blog-comments` 6/мин |
| POST | `/admin/{key}/lookup/{lookup}` | admin.resource.lookup | роли ресурса (A182): подстановка по значению поля (сайт банка, Wikidata, рег. номер в GLEIF, лента новостей), throttle 30/мин |
| POST, GET, GET | `/admin/blog/upload`, `/admin/blog/lookup?q=&type=&keys=&scope=link`, `/admin/blog/embed?type=&slug=` | admin.blog.* | admin, editor (A37): картинка в текст, поиск связей с каскадом (A575: `url` — путь на сайте; `scope=link` — ещё публикации и страницы для ссылки из текста), превью вставки |
| GET | `/author?c=рубрика` | author | все (A55): страница основателя; публикации — частичный ответ при `X-Partial: posts` |
| GET | `/brand` | brand | все (A564): обложки соцсетей TSOY, PNG рисуются в браузере (canvas), noindex; ссылка со страницы автора |
| GET | `/donate` | donate | все (A55): 302 → `/author#donate` |
| GET, PUT, POST | `/admin/author`, `/admin/author/refresh` | admin.author.* | admin, editor (A55); refresh — throttle 10/мин |
| GET | `/site.webmanifest` | manifest | все (A67): имя сайта из настроек, иконки `images/brand/icon-*.png` |
| GET | `/ratings/author`, `/ratings/author/{rating:slug}` | ratings.author, ratings.author.show | все (A301); черновик — только admin/editor |
| GET | `/perks?kind=`, `/perks/{perk:slug}` | perks.index, perks.show | все (A307) |
| GET, POST, GET, PUT, GET, PUT, DELETE | `/admin/author-ratings`, `/create`, `/{id}` (оценки), `/{id}/scores`, `/{id}/edit`, `/{id}` | admin.author-ratings.* | admin, editor (A303) |
| PUT | `/admin/perks/{id}/links` (links[]: key тип:slug, terms, visits, unlimited) | admin.perks.links | admin, editor (A308) |
| GET, PUT, DELETE | `/admin/widgets?area=`, `/admin/widgets/{area}` (rows — JSON), `/admin/widgets/{area}` | admin.widgets.index, admin.widgets.save, admin.widgets.reset | admin, editor без ограничения по странам (A63) |

## 7. Фронтенд: токены и функции (v2 «Bento», A13)

- CSS-переменные: `--bg --card --card-2 --border --line --text --muted --faint --ink --ink-text --primary --primary-text --brand-1..3 --ok --bad --warn --grad --grad-soft --grad-warm --radius --radius-sm --ease-out`. Темы: `[data-theme=light|dark]`, по умолчанию светлая (настройка `theme.default`).
- Классы (в `@layer components`): `.card` (= `.glass`), `.card-ink` (тёмная бенто-карточка с крупной цифрой), `.card-soft` (пастельный градиент), `.card-brand` (фирменный градиент), `.plate`, `.lift`, `.btn(-primary|-ghost|-outline|-brand)`, `.pill(.is-active)`, `.chip`, `.dot`, `.icon-tile`, `.list-row`, `.field`, `.input`, `.range`, `.table`, `.bank-mark`, `.meter`, `.topline` + `.ticker`, `.text-grad`, `.label`, `[data-reveal]`.
- Иконки: `@include('partials.icon', ['i' => 'piggy', 'c' => 'w-5 h-5'])`, список имён в самом partial.
- JS (Alpine): `$store.theme`, директива `x-count`, компонент `calc(rate)`; reveal через IntersectionObserver.
- A14: `$store.compare` (до 4 вкладов, localStorage `banq.compare`, панель `.compare-bar` в layouts.app), `depositFilters` (fetch списка без перезагрузки + replaceState), `depositCalc({amount, months, rate, effective})`, функция `depositIncome()`. Классы: `.check-pill .seg .switch .offer .feat .cmp-btn .compare-bar .rate-grid .cmp-table .spark-line .is-loading`. Иконки: check x plus minus filter clock trend down wallet refill withdraw phone lock back. Всё уважает `prefers-reduced-motion`.
- A18: токены `--s-author --s-objective --s-people`; классы `.kicker .num-hero .num-card .cells(.cols-2|.cols-3, .cell-label) .delta(-up|-down|-flat) .gauge .stars .star-pick .dist-row .bank-card .avatar`, `.seg > a(.is-active)` (сегмент-ссылки), `.table .is-sorted`. Partials: `gauge` ($score, $color, $size, $sub), `stars` ($score, $starSize), `delta` ($d, $unit). Иконки: pen users thumb quote award info user.
- A28: классы `.avatar.is-gen` (буква на градиенте, `--h` — оттенок пользователя), `.avatar-xl`, `.fav-btn(.is-on, .btn-like)`, `.pop` (меню в шапке), `.tabs` (вкладки кабинета), `.toast` (session status), `.level`, `.status-{approved,pending,rejected}` + `.status-dot`, `.cells.cols-4`, `.empty`. Alpine `favorite(on)` — переключение избранного fetch'ем. Иконки: heart bell camera trash pin grid calendar link.
- A33: `$store.cardCompare` (localStorage `banq.cardCompare`, та же фабрика `compareStore`), `cardFilters` (общий `catalogFilters` с вкладами), директива `x-tilt` (наклон и блик). Классы `.plastic*`, `.mini-card`, `.ps-*`, `.ps-tile`, `.level-dots`, `.card-offer`, `.key-nums`, `.perk`, `.score-bar`, `.ps-card`, `.tier-step`. Иконки: gift percent wifi plane coins cash layers crown.
- A53: хранилища сравнения по видам — `COMPARE_TYPES` в app.js: `$store.compare` (вклады), `cardCompare`, `packageCompare`, `bankCompare`, `systemCompare` (ключи `banq.*.compare`); `$store.compareAll` (`count` по всем видам, `of(type)`, `current` — вид для панели: последний тронутый → `<html data-compare>` раздела → первый непустой; `banq.compare.last`). У хранилища `word(n)` — склонение. Классы `.cmp-tabs .cmp-count .cmp-group .cmp-sub .cmp-tile .ps-cmp`. A441: `Alpine.data('comparePick', (endpoint, store, ids))` — окно «Добавить» на классах поиска (`.search-overlay .search-box .search-hit`).
- A84 кредиты (`resources/css/loans.css`): Alpine `loanFilters` (общий `catalogFilters`, список `#loan-results`), `loanCalc(opts)` (amount, months, rate, method annuity|differentiated, min/max/tmin/tmax → `calc` {first, last, interest, total, years[]}, `fits`, `share`, `years(n)`), `$store.loanCompare` (`banq.loans.compare`, A86). Классы `.loan-calc-bar .loan-calc-note .loan-offer(.is-first|.is-off) .loan-mark .loan-kind-ico .loan-pay .loan-pay-label .loan-actions .loan-split`. Иконка `car`. Хелпер `money_short()`.
- A272: витрина — `sitePalette(endpoint, page, icons)` — окно поиска (кнопка `.search-trigger` в шапке, событие `search-open`, ⌘K/Ctrl+K, «/»); недавние запросы — localStorage `banq.search.recent`. Классы `.search-overlay .search-box .search-hit(.is-active) .search-group* .search-chips .search-page-form .search-tabs .search-result`, `mark` — подсветка.
- A70: админка — `adminNav(current)` (A580: аккордеон — открыт один раздел `open`, режим «только иконки» с одним подменю `.admin-fly` (наведение с задержкой, щелчок закрепляет), `mobile` — выезжающая панель; localStorage `banq.admin.compact`), `adminPalette(endpoint, pages, actions)` (разделы и действия фильтруются на клиенте, записи — `/admin/search`). Классы `.admin-shell(.is-compact) .admin-side-* .admin-link(.is-on .is-soon) .admin-group* .admin-badge .admin-crumbs .dash-tile .dash-{brand,ink,plain} .dash-go .dash-row`. Макет: `crumbTail` — последняя крошка у страниц правки.
- A54: `.aud-tabs` (переключатель «Физлицам / Бизнесу / Все»; A65 — на экране до 480px делит ширину поровну), `.tier-badge` (`.is-img`), `.ps-logo`. Поле админки `type => 'image'` (`Resource::absorbUploads` → `public/uploads/{ключ ресурса}/`, SVG проверяется `Resource::safeSvg`; рядом остаётся поле пути/URL).
- A36: Blade-компонент `<x-hscroll label="…">` (resources/views/components/hscroll.blade.php, Alpine `hscroll`) — горизонтальная лента без скроллбара с фейдом и стрелками (`.hscroll`, `.hscroll-end`); `partials.catalog-soon` ($title, $text, $items, $links, $class) — пустой каталог; классы `.qs-bar .qs-field .qs-label .qs-chevron .qs-submit` (быстрый подбор на главной), `.hero-title .hero-rate` (кегль в `cqi`), `.ink-plate`, `.offers` (контейнер) + области `.offer-head/-rate/-feats/-actions`. `partials.fav`: параметр `$wide` вместо `$label`. `CardKind::genitivePlural()`; `.cmp-scroll` (закреплённая колонка сравнения), `.cb-short/.cb-long` (панель сравнения на телефоне). Глобально: `text-wrap: balance` у заголовков, `pretty` у абзацев, тонкие скроллбары.
- A133 разделы журнала: `.jtab(.is-active) .jtab-icon .jtab-text` (вкладки, `blog/_sections`), `.blog-hero[data-section]` + `--c` (шапка в цвете раздела), `.section-mark`; A135 виджет `.jsec-grid .jsec .jsec-n .jsec-heads`; A134 меню `.nav-tree(.is-open) .nav-tree-row .nav-tree-btn .nav-sub .nav-sub-link` (подменю «Журнала», в виде «иконки» скрыто).
- **A616–A620**: Alpine `bestRate`, `topRates`, `depositFilters({base, term, amount, preset})`, `depositCompare(sets)`, `cardFilters({sort})`, `$store.term`; шаблоны `widgets/_best_rate`, `cards/_plate`. Параметр `?term=all` у `/deposits` — любой срок.
- A37 журнал: `.blog-hero`, `.post-grid` (`.is-3`), `.post-card`, `.post-cover` (без картинки — рисунок линиями на цвете раздела, A615), `.read-progress`, `.post-sheet/.post-title/.post-byline`, `.toc` (+ `.toc-inline` на телефоне), `.reactions`, `.prose-banq` (типографика статьи: врезки `aside[data-tone=info|tip|warn|money]`, `.prose-table`, `td.num`), `.embed` (живая карточка продукта в тексте), `.ed-*` (редактор, `.ed-focus` — режим фокуса). Иконки: eye, share, copy, rss, tag, send, image, bold…redo, table, hr, bulb, box, save, highlight, maximize, reply.
- A52 галереи и лайтбокс: `figure[data-gallery][data-count]` (сетка «авто» по числу картинок, `grid-2`, `grid-3`, `masonry` — колонки, `slider` — `.gallery-track` + `.gallery-nav`/`.gallery-dots`), `.has-lightbox img[data-lb]` (курсор-лупа), `.lb*` (лайтбокс: всегда тёмный, `.lb-lock` на `<html>`), редактор `.ed-gallery`, `.ed-gi`, `.ed-figure`.
- A32 админка: тип поля `checks` (флажки, группы «Группа|подпись»), поля `virtual` с `value`-замыканием, хук `Resource::saved($model, $data)`.
- Шрифты: Onest (текст и заголовки), JetBrains Mono (бегущая строка). С A216 — свои файлы в сборке Vite, без Google Fonts; с A552 — переменные `@fontsource-variable/*`, `@font-face` в `resources/css/fonts.css` (имена семейств 'Onest', 'JetBrains Mono'), preload кириллицы и латиницы Onest в `partials/head`. Правило: в `<head>` никаких чужих CSS/JS — без VPN в РФ/КЗ они вешают страницу. Видео YouTube — заглушка `.yt-facade`, iframe только по клику (A217).
- **Дизайн-гайд (A17):** правила стиля — `docs/DESIGN.md`, наглядные примеры — `docs/design/guide.html`. Любой новый экран сверяется с чек-листом §12 гайда.
- Раскладка витрины: тёмная лента-тикер → шапка с пилюлями → левое меню → контент; на главной правая колонка 340px.
- **A56–A59 каркас** (`resources/css/shell.css`): `<html data-nav="full|icons|hidden">` (localStorage `banq.nav`, ставится до отрисовки в `partials/head`), `$store.nav` (`mode`, `drawer`, `set(m)`, `toggle()` — на ПК следующий вид по кругу, на телефоне выезжающее меню; `label()`), плагин `@alpinejs/focus` (`x-trap` в выезжающем меню). Классы: `.shell` (сетка меню · контент, колонка 228px / 52px / нет), `.side .side-inner .side-foot .side-pages`, `.nav-list .nav-group .nav-head .nav-link(.is-active|.is-soon) .nav-label .nav-soon` (в виде «иконки» подписи скрыты, подсказка — `data-tip`), `.nav-mode` (выбор вида), `.nav-toggle` (три черты меняют форму по виду), `.drawer(-backdrop|-head|-body|-foot)`, `.site-header(.is-scrolled) .header-row .header-pills`, `.logo .logo-pill .logo-mark(-lg)`, подвал `.site-footer .footer-card .footer-grid .footer-brand .footer-slogan .footer-col .footer-bottom .footer-sign`. Partials: `partials/shell/nav-list` ($groups), `partials/shell/nav-mode`. Пункты меню — `App\Support\Navigation` (`sections()` — все разделы по ключу, `header()`, `side()`, `item($key)`, `link($label, $url)`).
- **A545 стекло** (`polish.css`): токены `--glass-fx`, `--glass-edge` для стекла на фирменных поверхностях.
- **A540–A543 материалы карт** (`polish.css`): `.plastic` — кромка и глянцевая полоса за `--mx`; `.is-metal` — шлифовка; `.is-matte` — тёмный лицевой цвет (вычисляется в `partials/plastic`); сцена `.card-stage` + `.stage-card` на `cards/show`; `.fig-unit` — единица у цифры; `.pkg-stage` — карты пакета сверху карточки (`packages/_card`, A544). Тест `CardMaterialsTest`.
- **A530–A534 живые панели главной** (`polish.css`): Alpine `ratingBanner(kind, counts, interval)` в `resources/js/app.js`; баннер `widgets/ratings` — `.rb-tabs`, `.rb-spot`/`.rb-leader`, `.rb-row`/`.rb-meter` (до запуска Alpine виден первый: класс `.is-live`); плитки `widgets/products` — `.prod-top`, `.prod-num`, `.prod-stack`/`.prod-stack-card`, `.prod-bars`, `.prod-marks`, `.prod-foot`. Данные: `WidgetData::typeRatings()['boards']`, `typeProducts()` — `topCards`, `systemList`, `cheapest`, `rates`. Тест `LivePanelsTest`.
- **A510–A527 полировка** (`resources/css/polish.css`, подключён перед `mobile.css`): `.grid` по умолчанию `minmax(0, 1fr)`, `fieldset { min-width: 0 }` (слой base); пустые у всех строки сравнения не рисуются (`compare/_rows`, A524); `html.js` — признак живого скрипта, `[data-reveal]` прячется только под ним, `window.__banq` снимает таймер в `partials/head`; `$store.theme.toggle(event)` — круг View Transitions (`html.theme-vt`, `--vt-x/--vt-y/--vt-r`), `meta theme-color` по теме; `@view-transition` между страницами, имена `site-header`, `topline`, `site-side`; `.dep-leader-type`, `.w-empty`, `.jsec-tag`, `.rv-scores`, `.share-lbl`. Тест `FrontPolishTest`.
- **A396 телефон** (`resources/css/mobile.css`, без слоя — перебивает утилиты Tailwind; подключён последним в `app.css`): до 639px поля 10px, шапка 56px, `.card.p-6…p-12` → 16px, `h1.text-4xl/5xl` → 30px, абзацы `text-wrap: wrap`. Ряд действий `.act-row`: подписи `.lbl` скрыты, кнопки круглые 40px, `.act-main` — главная кнопка с подписью; «Войти» в шапке — `.act-icon` (значок `user`). Плитки `.cells.cols-3` без разрыва слов, таблицы статей шире колонками. До 899px `.card-offer` — сетка областей (пластик · название · цифры в 3 колонки · действия); в контейнере ≤440px `.offer` вклада без «Подробнее», избранное и сравнение под ставкой. Тест `MobileLayoutTest`.
- **Бренд (A56):** `public/images/brand/ta.svg` (знак TA, вектор), `favicon.svg`, `favicon-32.png`, `apple-touch-icon.png` (180), `og.jpg` (1200×630 — картинка для соцсетей по умолчанию; своя у публикации — `@section('og-image', '1')` + мета в `@push('head')`), `unlimited-story.png` (подпись в подвале), `ta-500.png`. Свой логотип/фавикон из настроек сайта заменяет знак.
- **A503 общая настройка группы:** `GroupConfig` (умолчания = встроенный список виджета), `Admin\GroupController` (`admin.group.*`), маршрут `group.config` → `/group/config.json`. Виджет 1.3.0 берёт его (или `data-config` у `<script>`), на каждой странице (HTTP-кэш минута), последний список — в localStorage.
- **A480–A481 группа TSOY:** `<tsoy-group look="logo" here="tsoy-in">` вокруг логотипа в шапке (A502, виджет 1.2.0) (имя пользователя — в приветствие), `<tsoy-group look="created">` в подвале, `<tsoy-badge kind="powered-id">` на входе; файл `public/group/tsoy-group.js`, версия в `?v=` в `partials/head`. TSOY.IN носит основной знак TSOY (`ta.svg` = `ta-tsoy.svg`), `ta-lines.svg` удалён.
- **A369 знак по сервисам:** T-трафарет (перекладина и ножка — одинаковые прямоугольники, шов между ними) + исходная Λ; форма одна, у сервиса свой цвет и фактура. tsoy.in — фиолет→циан: `ta.svg` сплошной (шапка, админка, страницы ошибок), `ta-lines.svg` в линиях (подвал, от 40 px). `ta-tsoy.svg` — личный знак автора (розово-фиолет→синий: страница и виджет автора, авторские рейтинги). Правила — брендбук «Айдентика TSOY».
- **A67 айдентика вне страниц:** `public/favicon.ico` (знак TA 16–64), `images/brand/icon-192.png`, `icon-512.png`, `icon-maskable-512.png`, `icon-maskable-192.png`, манифест (A602: `brand_icon()` — адрес иконки с версией файла, быстрые переходы, цвета по теме), `theme-color` по теме; страницы ошибок `resources/views/errors/{layout,403,404,419,429,500,503}` — без базы и Vite. A66: `Post::publicViews()` — просмотры на витрине с 50; скроллбары — в `@layer base`. A68: в Alpine для классов с серверным начальным значением — только объектный `:class="{ 'is-on': … }"`.
- **A320–A321 игра на 404:** `public/js/game404.js` (свой canvas, без Vite; грузится кнопкой `[data-play]` в `errors/404`, контейнер `[data-game]`; localStorage `banq.game404.best`; событие `banq:game404-closed`). В `errors/layout`: `@yield('after')`, `@stack('styles')`.
- **A59 ширина текста:** `.post-wrap[data-width=standard|wide|full][data-default]` на странице публикации и страницы; `$store.readWidth` (localStorage `banq.read` — выбор читателя важнее настройки материала), `<html data-read>` (во весь экран прячет боковое меню, не меняя `banq.nav`), переключатель `blog/_width` (`.read-width`, только ПК). В широком виде текст — колонкой `--measure` (46rem) по центру, таблицы/галереи/видео — во всю ширину, правая колонка уходит, оглавление — над текстом. Широкие таблицы (4+ колонки или не влезают): кнопка `.table-tools` «Развернуть таблицу» → `dialog.table-dialog` на весь экран (blog.js `tableTools()`).
- **A60–A63 главная и виджеты** (`resources/css/home.css`): `.hero` (Alpine `heroSlider(n, interval)` — автопрокрутка с полосами прогресса `--p`, пауза при наведении и скрытой вкладке, свайп; список «Главное» на xl), `.pulse` (бенто-цифры; A160 карточка курса `.fx-pulse` — Alpine `fxPulse(n, interval)`: листает валюты табло, пауза при наведении/фокусе/фоновой вкладке, клик и свайп — следующая, точки — выбор), `.news-list`, `.trend`, `.big-banner`, `.rating-banner`, `.dep-leaders`, `.prod-tiles`; админка — `widgetEditor` (`.wg-*`: строки, перетаскивание, каталог «Добавить», иконки из `<template id=wg-icons>`). Главными (`is_featured`) можно отметить несколько публикаций — они идут в Hero первыми.

## 8. Хелперы

| Функция | Что делает |
|---|---|
| `settings($key = null, $default = null)` | значение настройки или сам сервис Settings |
| `project_years()` | годы жизни проекта |
| `banq_version()` | A110: версия сайта — «0.<номер последнего PR>» из `changelog/`, запасная — `config('banq.version')` |
| `rate_format($rate)` | 16.350 → «16,35%»; A36: всегда два знака — 18 → «18,00%» |
| `percent_format($v)` | A36: без лишних нулей — 10 → «10%», 1.5 → «1,5%» (кэшбэк, доли) |
| `Bank::findByIdentifier($s)` | поиск по коду/имени/алиасу без учёта регистра, пробелов, дефисов |
| `DepositType::fromLabel($s)` | «Табу» → Savings и т.п. |
| `plural($n, 'вклад', 'вклада', 'вкладов')` | русское склонение по числу (A14) |
| `score_format($v, $decimals = 1)` | оценка 0–5: 4.62 → «4,6» (A18) |
| `money_format($v, $sign = '₸')` | «1 180 394 ₸» с неразрывными пробелами (A18) |
| `User::hasFavorite($model)`, `User::wants($key)`, `User::level($reviews, $helpful)`, `User::profileUrl()`, `avatarUrl()`, `location()` | избранное (один запрос на страницу), уведомления с умолчаниями `User::NOTIFY`, ступень автора `User::LEVELS` (A28) |
| `Username::generate($name)` | латиница из имени, уникально, без служебных слов (A28) |
| `Income::calc($amount, $months, $rate, $effective)` | доход: по ГЭСВ, иначе номинал с ежемесячной капитализацией (A14) |
| `country()` | текущая страна витрины или null (A21) |
| `currency_symbol($code = null)` | знак валюты: основная валюта страны → её знак (₸, сум), иначе $ € ₽ ¥ или код (A21) |
| `money_format($v, $sign = null)` | A21: по умолчанию знак валюты текущей страны |
| `Bank::findByIdentifier($s, $country = null)`, `Bank::inCountry($c = null)` | A21: поиск и выборка внутри страны (null — текущая) |
| `Country::guaranteeLimit($type, $currency)`, `guaranteeName()`, `regulatorName()`, `centralBankName()`, `genitive()` | A21: национальные данные страны |
| `php artisan banq:import {file} [--entity] [--format] [--mode] [--country] [--dry-run] [--json]` | A22 импорт в любом формате |
| `php artisan banq:export [entities*] [--format] [--country] [--bank=*] [--current] [--output]` | A22 экспорт |
| `php artisan banq:schema [entity]`, `php artisan banq:token {name} [--write] [--days]` | A22 схема формата, A23 токен API |
| `php artisan banq:fx-sync [--country=KZ] [--days=N] [--date=Y-m-d]` | A40 курсы центробанков; в расписании — каждый час (:07) |
| `php artisan banq:cache-prune` | A584 удалить просроченные файлы кеша; в расписании — раз в час |
| `php artisan banq:backup [--check=файл]` | A588 копия базы и картинок; `--check` — проверить готовую копию; в расписании — 02:40 |
| `php artisan banq:images-remote` | A595 копии чужих картинок; в расписании — каждые 10 минут; не вышло — ещё 2 попытки раз в сутки |
| `php artisan banq:images [--budget=50] [--purge]` | A566 WebP-копии картинок из `public/uploads` и `public/images`; в расписании — каждые 5 минут, не дольше 50 с за проход; `--purge` — удалить все копии |
| `php artisan banq:youtube-thumbs` | A285 скачать недостающие превью YouTube из статей в `public/uploads/yt`; в расписании — каждый час |

- `img_attrs($src, $sizes, $dims = false)` — A568 srcset/sizes своей картинки из WebP-копий (`ImageVariants::attributes`); `$sizes` — ширина места в вёрстке; width/height только с `$dims` (в grid-ячейках они раздувают картинку). Обложки — `@include('blog._cover', [..., 'imgSizes' => '…'])`, текст статьи — сам `PostRenderer` (`BODY_SIZES`)
- `slug($text, $sep = '-')` — A187 адрес из названия, русская транслитерация (`Str::slug(…, 'ru')`); использовать вместо `Str::slug` без языка

## 9. Конфиг `config/banq.php`

| Ключ | Что | Где используется |
|---|---|---|
| `currencies` | порядок валют | фильтр каталога, сетка ставок |
| `terms` | сроки в месяцах | сравнение (выбор срока) |
| `ratings.objective_weights` | веса критериев объективного рейтинга: rates .40, reliability .30, range .15, terms .15 | ObjectiveRating, методика на /ratings (A18) |
| `ratings.people_prior_weight`, `ratings.people_prior_mean` | байесовское среднее народного: 5 оценок по 3,5 | PeopleRating (A18) |
| `ratings.review_min_length` | минимум символов в отзыве (80) | ReviewController, форма (A18) |
| `ratings.reports_to_hide` | сколько жалоб читателей возвращают отзыв на модерацию (3) | ReviewController::report (A90) |
| `cards.features`, `cards.wallets` | подписи возможностей карт и кошельков (A30) | фильтры, карточка, админка |
| `typograph` | A36: вкл/выкл неразрывных пробелов (env `BANQ_TYPOGRAPH`) | Middleware Typography |
| `page_cache.ttl` | A563: секунд жизни готовой страницы гостя (env `BANQ_PAGE_CACHE_TTL`) | Middleware GuestPageCache |
| `backup.dir` | A588: папка ночных копий (env `BANQ_BACKUP_PATH`) | Services/Database/Backup |
| `changelog.path`, `changelog.repo` | A110: папка файлов выпусков (`changelog/`) и репозиторий для ссылок на PR/коммиты | Changelog, админка → Версии |
| `cards.compare_limit` | до 4 карт в сравнении | $store.cardCompare (A33) |
| `cards.score.debit`, `cards.score.credit` | веса «Оценки Banq» | CardScore (A33) |
| `loans.features`, `loans.compare_limit`, `loans.default_amount` (по валюте, `*` — прочие), `loans.score` (rate, effective, amount, term, ease) | A80 A81 особенности кредитов, сумма по умолчанию в калькуляторе каталога, веса «Оценки Banq» | фильтры, админка, LoanFilters, LoanScore |
| `fx.providers` | A40: код страны → класс RateProvider (KZ → НБРК, UZ → ЦБ РУз, RU → ЦБ РФ) | CurrencyRates::provider() |
| `fx.defaults`, `fx.auto_refresh` (env `BANQ_FX_AUTO_REFRESH`), `fx.retry_minutes`, `fx.trend_days` | A40: валюты по умолчанию, обновление при заходе, пауза между попытками (30 мин), глубина спарклайна (30 дн.) | CurrencyRates |
| `macro.providers`, `macro.rate_labels`, `macro.auto_refresh` (env `BANQ_MACRO_AUTO_REFRESH`), `macro.retry_hours` | A310: RU → ЦБ РФ, KZ → НБРК; название ставки по стране; обновление без cron раз в 6 ч | MacroIndicators |
| `ticker.sources` | A40: типы контента ленты (ключ → TickerSource) | Ticker, админка → Бегущая строка |
| `social.auto_refresh`, `social.keys.{youtube,telegram,vk}` | A55: обновление счётчиков при заходе, ключи API из .env | SocialStats |
| `Post::cascade($type, $model)`, `Post::syncLinks($keys, &$missing)`, `Post::about($model)`, `Post::linked()`, `Post::resolveLink('card:slug')` | A37 связи публикации с каскадом (не конфиг — справка) | редактор, обмен, страницы продуктов |
| ~~`kdif_limits`~~ | A21: удалено — лимиты живут в `countries.deposit_guarantee.limits` (для KZ те же 20 / 10 / 10 / 5 млн ₸) | `Country::guaranteeLimit()` |

## 10. Как добавить новый раздел (карты, кредиты…) — A21–A24

1. Модель и миграция с `bank_id` (страна — через банк; для международных сущностей вроде платёжных систем — свой `country_id` nullable или связь многие-ко-многим).
2. Сущность обмена `App\Services\Exchange\Entities\XxxEntity` + строка в `EntityRegistry` → сразу работает импорт/экспорт в админке, CLI и API, появляется в схеме.
3. Ресурс админки `App\Admin\Resources\XxxResource` + строка в `ResourceRegistry` → список, фильтры, форма, массовые действия; пункт меню — в `layouts/admin`.
4. Витрина: выборки через `Bank::inCountry()`, суммы — `currency_symbol()`, национальные названия — из `country()`.

5. Народный рейтинг (A90): строка в `App\Services\Reviews\ReviewTargets::TYPES` (класс, подписи, критерии, маршрут) + `@include('reviews._block', ['target' => $model])` и `reviews._badge` на странице → отзывы, форма, лента, рейтинг вида и модерация подхватят новый вид сами.

6. Автозаполнение (A180): `presets(?Model)` в ресурсе — справочник `['label', 'placeholder', 'help', 'clears', 'items' => [ключ => ['label', 'hint', 'search', 'taken', 'values' => атрибуты модели]]]` → над формой появится поиск «Заполнить из справочника» (`admin/resource/presets`, Alpine `presetFill`). Новая запись — заменяет все поля, правка — только пустые (или все — по флажку). Справочники — в `App\Support\Reference\*`. Поле: `'slug_from' => [поля]` — предпросмотр адреса (A188); `'suggest' => [значение => подпись] | Closure` — подсказки `<datalist>` (A189); страна новой записи — `adminCountry()` (A190). Адреса из названий — только хелпером `slug()` (A187, русская транслитерация). Подстановка по значению поля (A182): `lookups()` → `['key' => ['field', 'label', 'run' => fn ($value, Request, ?Model) => ['values', 'message']]]` → кнопка под полем, маршрут `admin.resource.lookup` (`POST /admin/{key}/lookup/{lookup}`), заполняются только пустые поля.

Пример раздела по этой схеме — «Карты» (A30–A33): `Card` + `CardEntity` + `CardResource` + `CardCatalog`; «Кредиты» (A80–A87): `Loan` + `LoanEntity` + `LoanResource` + `LoanCatalog` + `LoanCompare` — самый свежий и компактный образец. Международная сущность без страны — `PaymentSystem` (`home_country`, `countries`), карты страны выбираются через банк.

## 11. Курсы валют и бегущая строка — A40

- **Новая страна с курсами:** класс `App\Services\Currency\Providers\XxxProvider implements RateProvider` (fetch → `{date, rates[{currency, name, nominal, rate, change}]}`) + строка в `config('banq.fx.providers')` и валюты по умолчанию в `fx.defaults`. Всё остальное (хранение, карточка, лента, админка, cron) общее.
- **Новый тип ленты** (новости блога, лучшие карты…): класс `TickerSource` (label, hint, group(country) → `{title, href, items[{label, value?, delta?, href?}]}`) + строка в `config('banq.ticker.sources')` — появится в админке сам.
- Фолбэк: источник недоступен → статус в кеше `banq.fx.status.{KZ}`, витрина показывает последний сохранённый курс (`stale` — старше 3 дней — с пометкой).


## 12. Реклама и коды счётчиков — A50 A51

- **Коды** (`code_snippets`, `Snippets`): только в `layouts/app` (не в админке). Готовые сервисы — по ID из шаблона; «Свой код» — как есть. Новый сервис = строка в `CodeSnippet::PROVIDERS` + `ID_PATTERNS` + ветка в `Snippets::render()`.
- **Места**: ключ места стоит в шаблоне строкой `@include('ads.slot', ['slot' => 'key'])`. Сейчас: `home-wide` (home), `sidebar` (home, blog/index, blog/show), `feed-native` (blog/_grid), `article-inline` (blog/show через `AdServer::inject`). Новое место = запись в «Реклама → Места» + строка в шаблоне.
- **Выбор** (`AdServer::pick`): включено → лимит на страницу → места/форматы → страна → период → бюджет → частота (cookie `banq_ads`) → скрытые (`banq_ads_hide`) → кампания ещё не на странице → вес priority × weight. Нет своих — `fallback_code` места.
- **Учёт**: показ — `resources/js/ads.js` (IntersectionObserver ≥ 50% ≥ 1 с) → `POST /ads/e`; клик — `/ads/c/{метка}`. Метка `creative.campaign.slot.ts.nonce.hmac` (APP_KEY); каждая засчитывается один раз (кеш `ads:{impressions|clicks}:{nonce}`). Боты (`AdServer::BOTS`) и сотрудники не считаются.
- Кеши: `banq.snippets` (навсегда), `banq.ads.slots` (навсегда), `banq.ads.pool` (2 мин) — сбрасываются при сохранении моделей.
## 13. Флаги и страна в админке — A46

- **Флаг где угодно:** `<x-flag code="KZ" />`, `<x-flag currency="USD" :round="true" />`, в PHP — `Flags::img()` или `$country->flagImg()`. Эмодзи-флаги (`countries.flag`) — только там, где картинка невозможна (`<option>`): на Windows эмодзи-флаг — две буквы.
- **Новый ресурс админки со страной:** `countryScope()` → путь к id страны (`'country_id'`, `'bank.country_id'`, `'product.bank.country_id'`; `'id'` — сами страны), `countryNullable()` — запись без страны общая. ResourceController сам сузит список по плашке, вернёт 404 на чужую запись и не даст сохранить в чужую страну.
- **Свои страницы админки:** `app(AdminScope::class)->apply($query, 'country_id')`, код страны для выгрузок — `clampCode()` (сотрудник с ограничениями всегда получает свою страну).
- Ограничения сотрудника пока не касаются API-токенов и CLI (`banq:import`), а в табличном редакторе и импорте — только страна по умолчанию: строки с явным чужим банком движок обмена не отсекает.

## 13a. Универсальное сравнение — A53

- **Новый вид продукта** (кредиты, страховки…): класс `App\Services\Compare\Types\XxxCompare extends CompareType` (key, label, genitive, forms, icon, store, storageKey, catalogUrl, hint, items, head, rows, note) + строка в `CompareRegistry::TYPES` (убрать из `SOON`) + строка в `COMPARE_TYPES` (resources/js/app.js) + `@include('partials.compare-toggle', ['type' => 'xxx', 'item' => $m])` в каталоге. Страница, вкладка, плитка раздела, сохранение в кабинет, панель внизу — общие.
- Строки `rows()`: `['group' => 'Подзаголовок']` или `['label', 'value' => fn, 'num' => fn → ?float, 'dir' => 'max'|'min', 'big' => bool, 'small' => bool, 'href' => fn]`. Лучшее выделяется, если числа различаются и на экране значения не совпадают; «Только различия» прячет строки с одинаковым текстом.
- Сравниваются продукты одного вида; у каждого вида свой список до `limit()` (4).

## 14. Новости рынка и сбор данных — A100–A105

- **Новый источник новостей:** админка → Контент → Источники новостей (лента RSS/Atom/JSON Feed — вид сам; страница без ленты — вид «HTML», селекторы `item`, `title`, `link` «a@href», `date`, `summary`, `image`). Общим СМИ — «Только со словами», иначе в модерацию пойдёт всё подряд. «Публиковать без проверки» — только регулятору и самим банкам.
- **Как собирается:** cron `banq:news-fetch` каждые 10 мин → источники, у которых прошёл интервал (после ошибок — реже, до ×16) → `Fetcher` (robots.txt, пауза, ETag) → `FeedParser` → фильтр слов и возраста → `NewsTriage` (A230: не по теме — не сохраняем; бесспорное — сразу на сайт, спорное — на проверку с причиной; режим источника `publish_mode`; пороги `banq.news.topic_publish`/`topic_review`) → без повторов → `EntityLinker` → `news_items`. Пересмотр собранного без решения модератора — `banq:news-retriage`. Без cron — `NewsCollector::ensureFresh()` с главной и /news. Чистка старых непроверенных — `banq:news-fetch --prune` (ежедневно).
- **Права сайтов:** храним и показываем только заголовок, анонс ≤360 знаков, дату и ссылку на оригинал (через `/news/go`, nofollow). Полный текст — только своими словами через «В журнал» (черновик с `source_name/source_url`). Условия сайта — поле `terms_note` источника.
- **Сбор данных продуктов:** источник (админка → Данные → Источники данных) или пакет (`php artisan banq:harvest --file=… --country=KZ`, загрузка в «Сбор данных») → `HarvestManager::queue` делает dry-run движка обмена → в очередь, только если есть изменения → человек смотрит «было → стало» → «Применить» (импорт `source=parser`, история в `imports`). Ставки закрываются, не перезаписываются (движок обмена). Пакет из репозитория, который ни разу не собирали, планировщик ставит в очередь сам (A360); очереди и источники с ошибкой — на обзоре админки (A363).
- **Пакеты в репозитории** — `database/data/{страна}/*.json` в формате обмена + служебные `_sources` (адреса первоисточников), `_checked` (дата сверки), `_note`. Источник вида «file» с путём внутри `database/data`.
- **Новый вид сборщика** (например, PDF-тарифы): ветка в `HarvestManager::collect()` по `kind` + вариант в `HarvestSource::KINDS`; выход — пакет обмена.

## 15. Журнал изменений и версия сайта — A110

- **Каждый PR** добавляет `changelog/<номер PR>.md` (формат — `docs/CHANGELOG.md`): front matter `date`, `title`, `journal`, `summary`?, `version`?; разделы `### Новое / Улучшено / Исправлено / Техническое`. Версия = `0.<номер>`; текущая — у наибольшего номера.
- Проверка: шаг «Запись в журнале изменений» в `.github/workflows/tests.yml` (только pull_request; пропуск — Dependabot и метка `no-changelog`) + `tests/Feature/ChangelogTest.php` (все файлы разбираются).
- Где видно: `footer-ver` в подвале (точка — выпуск за 3 дня), низ меню админки, «Система» в обзоре админки, мастер установки; `/changelog`; админка → Сайт → «Версии».
- Что на сервере: `deploy.sh` пишет `storage/app/release.json` (`sha`, `deployed_at`); если `.git/HEAD` другой (откат) — показывается HEAD.

## 16. Типы организаций и виды вкладов — A200–A207

- **Банк**: `kind` (BankKind), `is_state`, `features` (список BankFeature). Новый банк без `features` получает `BankKind::typicalFeatures()`. Витрина: `/banks?kind=housing&can[]=cards` (BankController), чип типа и «что можно сделать» на `/banks/{slug}`, группа «Организация» в сравнении банков (`BankCompare`). Справочник формы — `BankResource::presets()` (типы + `BankResource::SPECIAL`: Отбасы, БРК, Al Hilal, Заман, Банк ДОМ.РФ, ВЭБ.РФ).
- **Вклад**: `kind` (DepositKind) — программа, `type` (DepositType) — режим операций. Каталог `/deposits` по умолчанию показывает `kind=standard`; вкладки видов (`DepositCatalog::kindCounts()`), `?kind=all` — все. Фильтры `interest=daily|monthly|end`, `cap=1` (на вклад), `nopenalty=1` (DepositTerms::NO_PENALTY).
- `Market::rates()` — только обычные вклады (лучшая ставка, бегущая строка, объективный рейтинг); `Market::allRates()` — все виды (счётчики, справочник банков).
- `Income::calc(..., capitalize, period)` — сложный процент по периоду начисления, `end` и выплата на счёт — простой.
- Шаблоны условий вклада — `DepositProductResource::templates()` (образовательный, жилстройсбережения, ПДС, исламский, ежедневная капитализация, штраф за досрочное…).
- Обмен данными: `banks.kind/is_state/features`, `deposit_products.kind/state_support/insured/interest_period/interest_to/early_*/penalty_*`; старое `capitalization` принимается при импорте и раскладывается на два поля, в экспорт не попадает.
- Новый вид вклада/тип организации — case в enum (label, hint, fromLabel); если нужен шаблон — строка в `templates()` / `SPECIAL`.

## 17. Вход через TSOY ID (SSO) — A280–A289

- Протокол — `integration.md` и `PORTAL_PROTOCOL.md` из репозитория TSID; здесь — OIDC Authorization Code + PKCE, RS256.
- Подключение: в SSO завести портал (адреса — на экране «Сайт → Вход через TSOY ID»), выдать «Ссылку установки», вставить её на этом экране. Подробно — `docs/SSO.md`.
- Сопоставление (SsoUsers::resolve): привязка из кабинета → sub → подтверждённая почта (одна запись, без TSOY ID) → владелец установки по почте → новая запись. По логину не сопоставляем.
- Роли (SsoUsers::sync): admin/editor из `roles` (карта ролей) или `access_level` ≥70/≥60. Повышает всегда, понижает только роль, выданную SSO (`claim_sources.role = tsoy-id`). Без scope roles права не трогаются.
- Профиль (A380–A381): копия из TSOY ID — при входе и по user.updated (claims в событии); аватар — SsoAvatar, файл `uploads/avatars/{id}-sso-{хеш}`, `claim_sources.avatar = tsoy-id`.
- События (SsoEvents): logout — по sid; user.blocked, user.deleted, access.revoked — отключение (данные целы); user.restored, access.granted, успешный вход — включение; merged — перенос sub.
- Профиль: OidcClaims::apply (A211) при каждом входе; кабинет → карточка «TSOY ID» (привязать / открыть).

## 18. Авторские рейтинги и плюшки — A300–A309

- Авторский рейтинг: `AuthorRating` (критерии, шкала, `score()` — среднее с весами, `ranked()` — места, одинаковый итог — одно место) + `AuthorRatingEntry`. Что можно оценивать — `App\Services\Ratings\AuthorSubjects` (ReviewTargets + плюшки). Места предмета — `AuthorPlaces::for()`, блок `ratings._author_places` на страницах банка, карты, вклада, кредита, пакета, МПС и плюшки.
- Старая авторская оценка банка 0–5 (`ratings.kind=author`, A18) осталась как была — колонка «Авторский» на /ratings.
- Плюшка: `Perk` + `PerkLink`. `PerkFinder::forModel()` — свои и унаследованные (карта ← уровень ← МПС; пакет ← карты; банк ← карты и пакеты сводкой «у N карт»; МПС ← уровни). Блок `perks._block`.
- Публикации связываются с плюшками (`perk:slug`) и авторскими рейтингами (`author_rating:slug`) — `Post::LINK_TYPES`; материал выходит на их страницах.
- JS: `ratingGrid`, `perkLinks`, общий `entityLookup` (поиск через `/admin/blog/lookup`) — `resources/js/app.js`. Стили — `resources/css/perks.css`.
- Пункт меню «Плюшки» (`Navigation::sections['perks']`), миграция ставит его в настроенное боковое меню после «Кредитов».

## 19. Тарифы таблицей и оболочка админки — A330–A334

- Тарифы — вид на сущности обмена, а не второй редактор: колонки и группы — `App\Support\Tariffs\TariffSheets`, клиент — `resources/js/sheet.js` (опции `groups`, `frozen`, `fixedRows`, `labels`/`display`, `marks`, `storeKey`), запись — `admin.exchange.grid.save`. Новая таблица = элемент в `TariffSheets::all()`.
- Карты, пакеты, кредиты — `fixedRows`: только существующие продукты, вставка из Excel с заголовками находит строки по банку и названию (`Grid::pasteOnto`). Вклады — ставки: новая строка = новая ставка, «удалить» = закрыть (правило 5).
- Журнал правок `data_changes` пишет `ChangeLog::record` только для сущностей из TariffSheets; длинные поля (описание, условия JSON) не пишутся.
- Оболочка (A332, A580): `layouts/admin` — тёмная панель `.admin-panel` (свои CSS-переменные внутри, те же у `.admin-fly`), разделы `.admin-group > .admin-head + .admin-group-body`, подпункты — `layouts/admin-nav-items` (общие для аккордеона и подменю иконок), аватар — `partials.avatar`, низ обзора — `.dash-cols > .dash-col`, верхняя панель `.admin-top` со страной (форма `admin.country` в выпадающем меню), тосты `toaster` (`window` событие `toast`, session('status')), `$wide` — страница без правого поля. Стили — `resources/css/admin.css`.
- Списки и карточки (A333–A334): `admin/resource/index` — `.stat-strip`, `.list-bar` + `.pill-select` (фильтры, на телефоне за `.list-ftoggle`), `.bulk-bar` (появляется при выборе, `bulkSelect.open` — строка открывает запись); `admin/resource/form` — `.rec-nav` (разделы, `recordForm.cur`), `.rec-side` (`.rec-info`, «Правки» из `RecordChanges`), `.rec-bar` (несохранённые правки, ⌘S, предупреждение при уходе), «Удалить» — меню «⋯» (`form="rec-delete"`). Свёртка групп флажков — `field.blade.php`, `.check-more`.

## 20. Уборка витрины — A606–A611

- `App\Support\SectionFill::has($раздел, ?$страна)` — есть ли записи (packages, loans, perks, reviews); им пользуются `Navigation::item()`, плитки главной, `CompareRegistry::visible()`, карта сайта. Новый раздел-каталог, который прячется пустым, — строка в `SECTIONS` и в `cached()`.
- `day_format($дата, 'F'|'M')` — дата публикации с годом, если год не текущий.
- `DepositProduct::operationsLabel()` — «Только пополнение» и т. п. по условиям вклада, а не по типу.
- `Bank::isOpen()` / `scopeOpen()` — банк работает и его страна показывается на сайте.
- Миграция `2026_12_31_010000_clean_up_storefront` — разовая чистка данных с откатом; её редиректы — `redirects.source = cleanup-2026-12`.
