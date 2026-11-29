<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * A150 · Пульс планировщика: cron (deploy/schedule.sh → schedule:run) раз в минуту отмечает время в кеше.
 * Пока пульс свежий, фоновые обновления «после ответа посетителю» (новости рынка, курсы, соцсети) не запускаются:
 * их и так делает cron, а в веб-запросе defer() держит обработчик PHP-FPM занятым до минуты —
 * при маленьком пуле это заканчивалось ответом Apache «503 Service Unavailable».
 */
class SchedulerPulse
{
    public const KEY = 'banq.schedule.pulse';

    /** Через сколько минут без отметки считаем, что cron не работает и пора обновлять от заходов. */
    public const STALE_MINUTES = 5;

    public static function beat(): void
    {
        Cache::put(self::KEY, time(), now()->addMinutes(self::STALE_MINUTES * 4));
    }

    public static function alive(): bool
    {
        $at = (int) Cache::get(self::KEY, 0);

        return $at > 0 && time() - $at < self::STALE_MINUTES * 60;
    }

    /** Можно ли запускать фоновое обновление из веб-запроса. */
    public static function webRefreshAllowed(): bool
    {
        return ! self::alive();
    }
}
