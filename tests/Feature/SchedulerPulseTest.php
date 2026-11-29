<?php

namespace Tests\Feature;

use App\Support\SchedulerPulse;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** A150 · Пульс планировщика: при живом cron сборы не запускаются из запросов посетителей. */
class SchedulerPulseTest extends TestCase
{
    use RefreshDatabase;

    public function test_pulse_is_fresh_only_after_recent_beat(): void
    {
        Cache::forget(SchedulerPulse::KEY);
        $this->assertFalse(SchedulerPulse::alive());
        $this->assertTrue(SchedulerPulse::webRefreshAllowed());

        SchedulerPulse::beat();
        $this->assertTrue(SchedulerPulse::alive());
        $this->assertFalse(SchedulerPulse::webRefreshAllowed());

        Cache::put(SchedulerPulse::KEY, time() - SchedulerPulse::STALE_MINUTES * 60 - 1, 600);
        $this->assertFalse(SchedulerPulse::alive());
    }

    public function test_scheduler_beats_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'banq:pulse');
        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);

        Cache::forget(SchedulerPulse::KEY);
        $event->run($this->app);
        $this->assertTrue(SchedulerPulse::alive());
    }

    public function test_web_refresh_of_rates_is_skipped_while_cron_is_alive(): void
    {
        config(['banq.fx.auto_refresh' => true]);
        $this->markInstalled();
        $country = \App\Models\Country::query()->where('code', 'KZ')->firstOrFail();
        Cache::forget('banq.fx.attempt.KZ');
        SchedulerPulse::beat();

        app(\App\Services\Currency\CurrencyRates::class)->ensureFresh($country);
        $this->assertFalse(Cache::has('banq.fx.attempt.KZ'));
    }
}
