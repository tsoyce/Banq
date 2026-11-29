#!/usr/bin/env bash
# A108 · Планировщик Laravel из cron (раз в минуту): сбор новостей рынка, курсы, сбор данных банков, чистка.
# Ставится в crontab владельца сайта сам — из deploy.sh. Тот же поиск PHP и пути SQLite (chroot), что в deploy.sh (A19, A29).
# A152 · cron пользователя tsoy работает в тюрьме jailkit (/usr/sbin/jk_chrootsh): там нет dirname, head, wc, stat, flock.
# Без dirname скрипт уходил в «/» и молча выходил — планировщик не запускался ни разу. Только встроенные команды bash,
# grep/cut/tr/mv и PHP.
set -uo pipefail
case "$0" in */*) cd "${0%/*}/.." || exit 1 ;; *) cd .. || exit 1 ;; esac
[ -f storage/app/installed.json ] || exit 0

if [ -z "${PHP_BIN:-}" ]; then
    for p in php /usr/bin/php83/bin/php /usr/bin/php84/bin/php /opt/php83/bin/php; do
        if command -v "$p" >/dev/null 2>&1; then PHP_BIN="$p"; break; fi
    done
fi
[ -n "${PHP_BIN:-}" ] || exit 1

if [ -z "${DB_DATABASE:-}" ] && [ -f .env ] && grep -q '^DB_CONNECTION=sqlite' .env; then
    db="$(grep -m1 '^DB_DATABASE=' .env | cut -d= -f2- | tr -d "\"' ")"
    if [ -n "$db" ] && [ "${db#/}" != "$db" ] && [ ! -f "$db" ]; then
        dir="$(pwd)"
        while [ "$dir" != "/" ]; do
            dir="${dir%/*}"; dir="${dir:-/}"
            if [ -f "$dir$db" ]; then export DB_DATABASE="$dir$db"; break; fi
        done
    fi
fi

log=storage/logs/schedule.log
if [ -f "$log" ] && [ "$("$PHP_BIN" -r 'echo (int) @filesize($argv[1]);' "$log" 2>/dev/null || echo 0)" -gt 1048576 ]; then
    mv -f "$log" "$log.1"
fi
exec "$PHP_BIN" artisan schedule:run --no-interaction >> "$log" 2>&1
