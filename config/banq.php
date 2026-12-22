<?php

// A01 · Конфигурация проекта TSOY.IN Banq (не секретная; секреты — в .env).
return [
    // A110 · запасная версия; настоящая — номер последнего выпуска в changelog/ (banq_version())
    'version' => '0.1.0',
    // A110 · Журнал изменений: папка с файлами выпусков и репозиторий (ссылки на PR и коммиты в админке)
    'changelog' => [
        'path' => base_path('changelog'),
        'repo' => 'https://github.com/tsoyce/Banq',
    ],
    // A317 · Старые адреса сайта (через запятую: bank.tsoy.in,www.tsoy.in) → 301 на хост APP_URL; пусто — выключено
    'host_aliases' => array_values(array_filter(array_map(fn ($h) => strtolower(trim($h)), explode(',', (string) env('BANQ_HOST_ALIASES', ''))))),
    // Файл-признак установки (null → storage/app/installed.json)
    'install_lock' => env('BANQ_INSTALL_LOCK'),
    // A36 · Экранная типографика (неразрывные пробелы) для HTML-ответов — App\Http\Middleware\Typography
    'typograph' => env('BANQ_TYPOGRAPH', true),

    // A291 · Журнал медленных показов (storage/logs/perf-*.log): порог по времени, мс, и по числу SQL; 0 — выключить
    'perf' => [
        'slow_ms' => (int) env('BANQ_PERF_SLOW_MS', 1000),
        'slow_queries' => (int) env('BANQ_PERF_SLOW_QUERIES', 100),
    ],
    // A563 · Кеш готовых страниц витрины для гостей (App\Http\Middleware\GuestPageCache), секунд. 0 — выключен
    'page_cache' => [
        'ttl' => (int) env('BANQ_PAGE_CACHE_TTL', 120),
    ],
    // A588 · Куда складывать ночные копии базы и картинок (App\Services\Database\Backup); пусто — storage/app/backups
    'backup' => [
        'dir' => env('BANQ_BACKUP_PATH') ?: storage_path('app/backups'),
    ],
    // A400 · Краулеры на адресах с фильтрами: показов в минуту с одного адреса, потом 429. 0 — без ограничения
    'bots' => [
        'per_minute' => (int) env('BANQ_BOTS_PER_MINUTE', 20),
    ],
    // A55 · Соцсети: ключи API для счётчиков подписчиков (можно задать и в админке → «Автор и соцсети»)
    'social' => [
        'auto_refresh' => env('BANQ_SOCIAL_AUTO_REFRESH', true),
        'keys' => [
            'youtube' => env('BANQ_YOUTUBE_API_KEY'),
            'telegram' => env('BANQ_TELEGRAM_BOT_TOKEN'),
            'vk' => env('BANQ_VK_SERVICE_TOKEN'),
        ],
    ],
    'currencies' => ['KZT', 'USD', 'EUR', 'RUB', 'CNY'],
    'terms' => [1, 3, 6, 9, 12, 18, 24, 36],
    // A21 · Лимиты гарантии вкладов перенесены в страну: countries.deposit_guarantee.limits (Country::guaranteeLimit).
    // A18 · Рейтинги банков. Формула объективного — App\Services\Ratings\ObjectiveRating, описание — /ratings#method
    'ratings' => [
        'objective_weights' => [
            'rates' => 0.40,       // ставки относительно рынка по каждому типу вклада
            'reliability' => 0.30, // КФГД, возраст, размер активов, капитал
            'range' => 0.15,       // широта линейки: сколько типов вкладов есть
            'terms' => 0.15,       // удобство: онлайн-открытие, вклад со снятием
        ],
        // Народный: байесовское среднее — пока отзывов мало, оценка тянется к среднему по рынку
        'people_prior_weight' => 5,
        'people_prior_mean' => 3.5,
        'review_min_length' => 80,
        'reports_to_hide' => 3, // A90 · столько жалоб читателей возвращают отзыв на модерацию
    ],
    // A30 · Карты: подписи особенностей (cards.features), кошельков (payment_systems.wallets)
    'cards' => [
        'features' => [
            'contactless' => 'Бесконтактная оплата',
            'apple_pay' => 'Apple Pay',
            'google_pay' => 'Google Pay',
            'samsung_pay' => 'Samsung Pay',
            'multicurrency' => 'Мультивалютная',
            'installments' => 'Рассрочка',
            'cashback_categories' => 'Кэшбэк по категориям',
            'lounge' => 'Бизнес-залы',
            'travel_insurance' => 'Страхование путешествий',
            'concierge' => 'Консьерж',
            'metal' => 'Металлическая',
            'custom_design' => 'Свой дизайн',
            'free_transfers' => 'Бесплатные переводы',
            'kids' => 'Для детей',
        ],
        'wallets' => [
            'apple_pay' => 'Apple Pay', 'google_pay' => 'Google Pay', 'samsung_pay' => 'Samsung Pay', 'garmin_pay' => 'Garmin Pay',
            'huawei_pay' => 'Huawei Pay', 'mir_pay' => 'Mir Pay',
        ],
        'compare_limit' => 4,
        // A33 · «Оценка Banq» карты (App\Services\Cards\CardScore): 1 + 4 × Σ(вес × доля от лучшего на рынке)
        'score' => [
            'debit' => ['cashback' => 0.35, 'fee' => 0.30, 'balance' => 0.20, 'features' => 0.15],
            'credit' => ['grace' => 0.35, 'rate' => 0.25, 'fee' => 0.25, 'cashback' => 0.15],
        ],
    ],
    // A80 · Кредиты: подписи особенностей (loans.features), калькулятор каталога, «Оценка Banq» (App\Services\Loans\LoanScore)
    'loans' => [
        'features' => [
            'early_free' => 'Досрочно без штрафа',
            'no_fees' => 'Без комиссий за выдачу',
            'insurance_optional' => 'Страховка по желанию',
            'payment_holidays' => 'Кредитные каникулы',
            'grace' => 'Отсрочка первого платежа',
            'salary_discount' => 'Скидка зарплатным клиентам',
            'gov_program' => 'Госпрограмма',
            'islamic' => 'Исламское финансирование',
            'to_card' => 'Деньги на карту',
            'cash' => 'Наличными',
            'new_building' => 'Новостройка',
            'secondary' => 'Вторичное жильё',
            'new_car' => 'Новое авто',
            'used_car' => 'Авто с пробегом',
            'green' => 'Зелёный кредит',
        ],
        'compare_limit' => 4,
        // сумма по умолчанию в калькуляторе каталога — по валюте страны (× LoanKind::amountFactor при выбранном виде)
        'default_amount' => ['KZT' => 2_000_000, 'RUB' => 500_000, 'UZS' => 50_000_000, 'KGS' => 300_000, 'BYN' => 15_000, 'USD' => 5_000, 'EUR' => 5_000, '*' => 1_000_000],
        // 1 + 4 × Σ(вес × доля от лучшего среди кредитов того же вида)
        'score' => ['rate' => 0.40, 'effective' => 0.15, 'amount' => 0.15, 'term' => 0.10, 'ease' => 0.20],
    ],
    // A40 · Официальные курсы валют: источник — центробанк страны (код страны → класс RateProvider)
    'fx' => [
        'providers' => [
            'KZ' => App\Services\Currency\Providers\NbrkProvider::class,
            'UZ' => App\Services\Currency\Providers\CbuProvider::class,
            'RU' => App\Services\Currency\Providers\CbrProvider::class,
        ],
        // валюты в карточке и ленте, пока в админке не выбраны свои
        'defaults' => ['KZ' => ['USD', 'EUR', 'RUB', 'CNY'], 'UZ' => ['USD', 'EUR', 'RUB', 'KZT'], 'RU' => ['USD', 'EUR', 'CNY', 'KZT']],
        // обновлять при заходе посетителя, если курса на сегодня нет (после ответа, без cron)
        'auto_refresh' => env('BANQ_FX_AUTO_REFRESH', true),
        'retry_minutes' => 30,   // не чаще раза в N минут на страну
        'trend_days' => 30,      // глубина спарклайна
    ],
    // A310 · Ключевая ставка и инфляция: источник — центробанк страны (код → App\Services\Macro\MacroProvider); у остальных — ручной ввод
    'macro' => [
        'providers' => [
            'RU' => App\Services\Macro\Providers\CbrMacroProvider::class,
            'KZ' => App\Services\Macro\Providers\NbrkMacroProvider::class,
        ],
        // как ставку называет центробанк страны; по умолчанию — «Ключевая ставка»
        'rate_labels' => ['KZ' => 'Базовая ставка', 'UZ' => 'Основная ставка', 'KG' => 'Учётная ставка', 'BY' => 'Ставка рефинансирования', 'AM' => 'Ставка рефинансирования'],
        'auto_refresh' => env('BANQ_MACRO_AUTO_REFRESH', true), // без cron — после ответа посетителю
        'retry_hours' => 6,
    ],
    // A40 · Типы контента бегущей строки (ключ → App\Services\Ticker\TickerSource). Порядок и выбор — в админке.
    'ticker' => [
        'sources' => [
            'currency' => App\Services\Ticker\Sources\CurrencySource::class,
            'macro' => App\Services\Ticker\Sources\MacroSource::class, // A315
            'deposit_rates' => App\Services\Ticker\Sources\DepositRatesSource::class,
            'text' => App\Services\Ticker\Sources\TextSource::class,
        ],
    ],
    // A100 · Вежливый сборщик (новости и данные): User-Agent со ссылкой на страницу о боте, паузы, лимиты
    'crawl' => [
        'user_agent' => env('BANQ_CRAWL_UA', 'BanqBot/1.0 (+'.rtrim((string) env('APP_URL', 'https://tsoy.in'), '/').'/bot)'),
        'delay' => (float) env('BANQ_CRAWL_DELAY', 1.5), // секунд между запросами к одному сайту (больше — если просит Crawl-delay)
        'timeout' => 15,
        'max_bytes' => 5_000_000,
    ],
    // A100 · Новости рынка из внешних источников
    'news' => [
        'auto_refresh' => env('BANQ_NEWS_AUTO_REFRESH', true), // без cron: собрать «созревшие» источники после ответа посетителю
        'refresh_minutes' => 15,   // не чаще раза в N минут
        'per_run' => 2,            // источников за один такой проход (A150: было 4 — без cron обработчик PHP держался до минуты)
        'summary_chars' => 360,    // анонс — не больше; полный текст не храним
        'keep_days' => 120,        // отклонённые и непроверенные старше — удаляются (banq:news-fetch --prune)
        'topic_publish' => 6,      // A230 · очки темы «банки и финансы»: от стольких — по теме (NewsTriage)
        'topic_review' => 3,       // A230 · от стольких до topic_publish — «на грани», на проверку; меньше — не сохраняем
    ],
    // A103 · Сбор данных продуктов: пакеты в репозитории (вид источника «file»)
    'harvest' => [
        'data_path' => database_path('data'),
    ],
];
