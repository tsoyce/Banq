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

echo "→ composer install"
$COMPOSER_BIN install --no-dev --optimize-autoloader --no-interaction

echo "→ права на запись"
mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache public/uploads
chmod -R ug+rwX storage bootstrap/cache public/uploads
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
        "$PHP_BIN" artisan optimize:clear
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
    if ! printf '%s\n' "$current" | grep -q 'banq-schedule'; then
        if { printf '%s\n' "$current" | grep -v '^$' || true; echo "$line"; } | crontab -; then
            echo "→ cron: планировщик добавлен (каждую минуту)"
        else
            echo "→ cron: не удалось добавить — добавь вручную: $line"
        fi
    fi
fi

echo "✓ готово"
