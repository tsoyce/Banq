<?php

namespace App\Services\Deposits;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\RateChangesDigest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * A589 · Рассылка «Ставки в избранном» (banq:rate-alerts, раз в день).
 *
 * Раньше исключение на одном адресе останавливало всех следующих, а общая отметка не сохранялась: завтра первые
 * получали то же письмо снова. Теперь очередь {id пользователя: с какого момента изменения} пишется в базу вместе
 * с отметкой ДО первого письма, и каждый вычёркивается сразу после своего. Обрыв процесса или сбой адреса — остаток
 * уйдёт со следующим запуском, без повторов остальным. Дольше KEEP_DAYS один адрес не пробуем.
 */
class RateAlerts
{
    public const MARK = 'rate_alerts.checked_at';

    public const QUEUE = 'rate_alerts.queue';

    private const KEEP_DAYS = 7;

    public function __construct(private RateChanges $rates) {}

    /** @return array{changes: int, sent: int, failed: int}|null null — первый запуск: только отметка, без рассылки истории */
    public function run(): ?array
    {
        $now = now();
        $mark = Setting::query()->firstWhere('key', self::MARK)?->value;
        if (! $mark) {
            $this->save(self::MARK, $now->toIso8601String());

            return null;
        }

        $queue = array_filter((array) (Setting::query()->firstWhere('key', self::QUEUE)?->value ?? []),
            fn ($since) => Carbon::parse($since)->gte($now->copy()->subDays(self::KEEP_DAYS)));
        $fresh = $this->rates->since(Carbon::parse($mark), null, $now);
        foreach ($this->fans($fresh->pluck('product.id')->unique()->all()) as $u) {
            $queue[$u->id] ??= $mark; // уже в очереди — ждёт с более раннего момента
        }
        $this->save(self::QUEUE, $queue);
        $this->save(self::MARK, $now->toIso8601String());

        $sent = $failed = 0;
        $users = User::query()->whereKey(array_keys($queue))->with(['favorites' => fn ($q) => $q->where('favoritable_type', 'deposit')])->get()->keyBy('id');
        $changes = []; // изменения с одного момента считаем один раз на всех
        foreach ($queue as $id => $since) {
            $u = $users->get($id);
            if ($u && $u->wants('rate_changes')) {
                $changes[$since] ??= $since === $mark ? $fresh : $this->rates->since(Carbon::parse($since), null, $now);
                $favorites = $u->favorites->pluck('favoritable_id')->all();
                $mine = $changes[$since]->filter(fn ($c) => in_array($c['product']->id, $favorites, true))->values();
                try {
                    if ($mine->isNotEmpty()) {
                        $u->notify(new RateChangesDigest($mine));
                        $sent++;
                    }
                } catch (Throwable $e) {
                    report($e);
                    $failed++;

                    continue; // остаётся в очереди
                }
            }
            unset($queue[$id]);
            $this->save(self::QUEUE, $queue);
        }

        return ['changes' => $fresh->count(), 'sent' => $sent, 'failed' => $failed];
    }

    /** Кому писать: вклад в избранном и уведомление включено. */
    private function fans(array $productIds): Collection
    {
        return $productIds === [] ? collect() : User::query()
            ->whereHas('favorites', fn ($q) => $q->where('favoritable_type', 'deposit')->whereIn('favoritable_id', $productIds))
            ->get()->filter(fn ($u) => $u->wants('rate_changes'));
    }

    /** Без событий: служебная отметка не должна сбрасывать кеш страниц после каждого письма (A584). */
    private function save(string $key, mixed $value): void
    {
        Setting::withoutEvents(fn () => Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'group' => 'system']));
    }
}
