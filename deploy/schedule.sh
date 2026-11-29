#!/usr/bin/env bash
# A108 · Планировщик Laravel из cron (раз в минуту): сбор новостей рынка, курсы, сбор данных банков, чистка.
# Ставится в crontab владельца сайта сам — из deploy.sh. Тот же поиск PHP и пути SQLite (chroot), что в deploy.sh (A19, A29).
set -uo pipefail
cd "$(dirname "$0")/.."
[ -f storage/app/installed.json ] || exit 0

if [ -z "${PHP_BIN:-}" ]; then
    for p in php /usr/bin/php83/bin/php /usr/bin/php84/bin/php /opt/php83/bin/php; do
        if command -v "$p" >/dev/null 2>&1; then PHP_BIN="$p"; break; fi
    done
fi
[ -n "${PHP_BIN:-}" ] || exit 1

if [ -z "${DB_DATABASE:-}" ] && [ -f .env ] && grep -q '^DB_CONNECTION=sqlite' .env; then
    db="$(grep '^DB_DATABASE=' .env | head -1 | cut -d= -f2- | tr -d "\"' ")"
    if [ -n "$db" ] && [ "${db#/}" != "$db" ] && [ ! -f "$db" ]; then
        dir="$(pwd)"
        while [ "$dir" != "/" ]; do
            dir="$(dirname "$dir")"
            if [ -f "$dir$db" ]; then export DB_DATABASE="$dir$db"; break; fi
        done
    fi
fi

log=storage/logs/schedule.log
[ -f "$log" ] && [ "$(wc -c < "$log")" -gt 1048576 ] && mv -f "$log" "$log.1"
exec "$PHP_BIN" artisan schedule:run --no-interaction >> "$log" 2>&1
