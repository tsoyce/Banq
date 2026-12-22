#!/usr/bin/env bash
# A11 · Деплой на боевой сервер BrainyCP. Запуск на сервере из папки проекта:
#   cd /home/tsoy/sites/banqofbank && bash deploy.sh
# Первый запуск: после него открыть сайт в браузере → мастер установки.
set -euo pipefail
cd "$(dirname "$0")"

# A19 · В BrainyCP php может не быть в PATH: ищем PHP 8.3/8.4 в типичных местах панели.
if [ -z "${PHP_BIN:-}" ]; then
    for p in php /usr/bin/php83/bin/php /usr/bin/php84/bin/php /opt/php83/bin/php; do
        if command -v "$p" >/dev/null 2>&1; then PHP_BIN="$p"; break; fi
    done
fi
PHP_BIN="${PHP_BIN:?не найден PHP — задай PHP_BIN=/путь/к/php}"
COMPOSER_BIN="${COMPOSER_BIN:-$PHP_BIN $(command -v composer || echo /usr/local/bin/composer)}"
# A19 · Кеш config/route/view хранит абсолютные пути. Если PHP-FPM сайта работает в chroot
# (BrainyCP: chroot = /home/tsoy, сайт видит /sites/...), кеш из консоли ломает сайт.
# Поэтому по умолчанию кеши только очищаются; ARTISAN_CACHE=1 — включить кеширование на сервере без chroot.
ARTISAN_CACHE="${ARTISAN_CACHE:-0}"

# A35 · Автодеплой (deploy/banq-deploy) сам ставит проверенный CI коммит и просит не тянуть main дальше.
if [ "${DEPLOY_SKIP_PULL:-0}" != "1" ]; then
    echo "→ git pull"
    git pull --ff-only
fi

# A585 · Файлы прошлых сборок. Выкладка удаляет app-….css, а у посетителя (и в кеше страниц) ещё страница со ссылкой на
# него — сайт показывался без стилей. Удалённые за двое суток достаём из git в public/build-prev, отдаёт их .htaccess.
# Не вышло — выкладку не останавливаем.
echo "→ файлы прошлых сборок"
mkdir -p public/build-prev
find public/build-prev -type f -mtime +2 -delete 2>/dev/null || true
for c in $(git log --since="2 days ago" --no-renames --diff-filter=D --format=%H -- public/build/assets 2>/dev/null || true); do
    while IFS= read -r f; do
        old="public/build-prev/${f##*/}"
        [ -n "$f" ] && [ ! -f "$f" ] && [ ! -f "$old" ] || continue
        git show "$c^:$f" > "$old.tmp" 2>/dev/null && mv -f "$old.tmp" "$old" || rm -f "$old.tmp"
    done < <(git diff --name-only --no-renames --diff-filter=D "$c^" "$c" -- public/build/assets 2>/dev/null || true)
done
chmod -R ug+rwX,o+rX public/build-prev || true

# A151 · composer install переписывает vendor/ и bootstrap/cache/packages.php под работающим сайтом — запросы в эти
# секунды падали («packages.php: No such file», «Class "view" does not exist», 503). Запускаем его, только если
# composer.lock изменился (отпечаток — vendor/.banq-lock) или vendor/ нет. COMPOSER_FORCE=1 — поставить заново.
lock_hash="$(sha1sum composer.lock 2>/dev/null | cut -d' ' -f1)"
if [ "${COMPOSER_FORCE:-0}" = "1" ] || [ ! -f vendor/autoload.php ] || [ "$(cat vendor/.banq-lock 2>/dev/null)" != "$lock_hash" ] \
    || [ vendor/composer/installed.json -nt vendor/.banq-lock ]; then  # composer запускали в обход (откат banq-deploy)
    echo "→ composer install"
    $COMPOSER_BIN install --no-dev --optimize-autoloader --no-interaction
    printf '%s\n' "$lock_hash" > vendor/.banq-lock
else
    echo "→ composer: зависимости не менялись — пропуск"
fi

echo "→ права на запись"
mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache public/uploads public/img
chmod -R ug+rwX storage bootstrap/cache public/uploads public/img
[ -f .env ] && chmod ug+rw .env

# A29 · SQLite в chroot: в .env путь как его видит сайт (/sites/...), из консоли файл лежит глубже
# (/home/tsoy/sites/...). Если файла по пути из .env нет — ищем его под родительскими папками проекта.
if [ -z "${DB_DATABASE:-}" ] && [ -f .env ] && grep -q '^DB_CONNECTION=sqlite' .env; then
    db="$(grep '^DB_DATABASE=' .env | head -1 | cut -d= -f2- | tr -d "\"' ")"
    if [ -n "$db" ] && [ "${db#/}" != "$db" ] && [ ! -f "$db" ]; then
        dir="$(pwd)"
        while [ "$dir" != "/" ]; do
            dir="$(dirname "$dir")"
            if [ -f "$dir$db" ]; then export DB_DATABASE="$dir$db"; echo "→ SQLite (chroot): $DB_DATABASE"; break; fi
        done
    fi
fi

if [ -f storage/app/installed.json ]; then
    echo "→ миграции и кеши"
    "$PHP_BIN" artisan migrate --force
    if [ "$ARTISAN_CACHE" = "1" ]; then
        "$PHP_BIN" artisan config:cache
        "$PHP_BIN" artisan route:cache
        "$PHP_BIN" artisan view:cache
    else
        # A151 · Не optimize:clear: он удаляет bootstrap/cache/packages.php и services.php (clear-compiled) и весь кеш
        # приложения — параллельные запросы собирали манифест одновременно и падали. Чистим только кеши путей/конфига
        # (на chroot-сервере их и так нет); шаблоны Blade пересобираются сами по времени изменения файла.
        "$PHP_BIN" artisan config:clear
        # A403 · Маршруты и события в кеше путей не хранят — chroot им не мешает. Без кеша каждый показ заново читал
        # routes/web.php (~350 маршрутов) и искал слушателей. Не вышло — работаем без кеша, как раньше.
        "$PHP_BIN" artisan route:cache || "$PHP_BIN" artisan route:clear
        "$PHP_BIN" artisan event:cache || "$PHP_BIN" artisan event:clear
    fi
else
    echo "→ сайт ещё не установлен: открой его в браузере, запустится мастер установки"
fi

# A110 · Что стоит на сервере: коммит и время выкладки — для «Админка → Сайт → Версии»
sha="$(git rev-parse HEAD 2>/dev/null || true)"
if [ -n "$sha" ]; then
    mkdir -p storage/app
    printf '{"sha":"%s","deployed_at":"%s"}\n' "$sha" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > storage/app/release.json
    echo "→ версия: коммит ${sha:0:7}"
fi

# A108 · Планировщик (новости рынка, курсы, сбор данных): строка в crontab владельца сайта — один раз, без повторов.
#   BANQ_CRON=0 — не трогать crontab.
if [ "${BANQ_CRON:-1}" = "1" ] && command -v crontab >/dev/null 2>&1; then
    line="* * * * * bash $(pwd)/deploy/schedule.sh # banq-schedule"
    current="$(crontab -l 2>/dev/null || true)"
    # A404 · Строка стояла дважды — schedule:run запускался два раза в минуту (~95 МБ и четверть ядра на каждый старт).
    #   Лишние копии убираем, оставляем первую.
    if [ "$(printf '%s\n' "$current" | grep -c 'banq-schedule' || true)" -gt 1 ]; then
        if printf '%s\n' "$current" | awk '/banq-schedule/ { if (seen++) next } { print }' | crontab -; then
            echo "→ cron: убраны повторы строки планировщика"
            current="$(crontab -l 2>/dev/null || true)"
        fi
    fi
    if ! printf '%s\n' "$current" | grep -q 'banq-schedule'; then
        if { printf '%s\n' "$current" | grep -v '^$' || true; echo "$line"; } | crontab -; then
            echo "→ cron: планировщик добавлен (каждую минуту)"
        else
            echo "→ cron: не удалось добавить — добавь вручную: $line"
        fi
    fi
fi

echo "✓ готово"
