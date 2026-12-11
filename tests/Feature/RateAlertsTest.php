<?php

namespace Tests\Feature;

use App\Models\DepositProduct;
use App\Models\DepositRate;
use App\Models\User;
use App\Notifications\RateChangesDigest;
use App\Services\Deposits\RateChanges;
use App\Services\Import\DepositImporter;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** A373 · «Ставки в избранном»: изменения ставок, письмо подписанным, блок в кабинете. */
class RateAlertsTest extends TestCase
{
    use RefreshDatabase;

    private DepositProduct $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
        app(DepositImporter::class)->import(base_path('tests/fixtures/deposits-matrix.xlsx'), 'deposits.xlsx', sheets: ['Лист2']);
        $this->product = DepositProduct::query()->whereHas('rates', fn ($q) => $q->whereNull('valid_to'))->firstOrFail();
    }

    /** Новая ставка закрывает старую (правило 5) — как это делает обмен данными. */
    private function change(DepositProduct $p, float $delta): DepositRate
    {
        $old = $p->rates()->whereNull('valid_to')->orderBy('id')->firstOrFail();
        $day = today()->addDay()->toDateString();
        $old->update(['valid_to' => $day]);

        return DepositRate::create(['deposit_product_id' => $p->id, 'currency' => $old->currency, 'term_months' => $old->term_months,
            'amount_from' => $old->amount_from, 'amount_to' => $old->amount_to, 'rate' => (float) $old->rate + $delta, 'valid_from' => $day]);
    }

    private function fan(array $attrs = []): User
    {
        $u = User::factory()->create($attrs + ['role' => 'user', 'notify' => ['rate_changes' => true]]);
        $u->favorites()->create(['favoritable_type' => 'deposit', 'favoritable_id' => $this->product->id]);

        return $u;
    }

    public function test_changes_list_only_replaced_rates(): void
    {
        $since = now()->subMinute();
        $this->assertCount(0, app(RateChanges::class)->since($since), 'первые ставки вклада — не изменения');

        $new = $this->change($this->product, 0.5);
        $c = app(RateChanges::class)->since($since, [$this->product->id]);
        $this->assertCount(1, $c);
        $this->assertSame((float) $new->rate, $c[0]['new']);
        $this->assertEqualsWithDelta($c[0]['new'] - 0.5, $c[0]['old'], 0.0001);
        $this->assertCount(0, app(RateChanges::class)->since($since, []));
    }

    public function test_digest_goes_only_to_subscribed_fans_once(): void
    {
        Notification::fake();
        $fan = $this->fan();
        $quiet = $this->fan(['email' => 'quiet@example.com', 'notify' => ['rate_changes' => false]]);
        $stranger = User::factory()->create(['role' => 'user', 'notify' => ['rate_changes' => true]]);

        $this->artisan('banq:rate-alerts')->expectsOutputToContain('Отметка')->assertSuccessful();
        $this->travel(1)->minutes();
        $this->change($this->product, -0.25);
        $this->travel(1)->minutes();

        $this->artisan('banq:rate-alerts')->expectsOutputToContain('писем: 1')->assertSuccessful();
        Notification::assertSentToTimes($fan, RateChangesDigest::class, 1);
        Notification::assertSentTo($fan, RateChangesDigest::class, fn ($n) => $n->changes->count() === 1
            && str_contains(RateChangesDigest::line($n->changes[0]), '↓'));
        Notification::assertNothingSentTo($quiet);
        Notification::assertNothingSentTo($stranger);

        $this->travel(1)->minutes();
        $this->artisan('banq:rate-alerts')->expectsOutputToContain('писем: 0')->assertSuccessful();
        Notification::assertSentToTimes($fan, RateChangesDigest::class, 1);
    }

    public function test_favorites_page_shows_recent_changes(): void
    {
        $fan = $this->fan();
        $this->actingAs($fan)->get('/account/favorites')->assertOk()->assertDontSee('Ставки изменились за 30 дней');
        $this->change($this->product, 1.0);
        $this->get('/account/favorites')->assertOk()->assertSee('Ставки изменились за 30 дней')->assertSee($this->product->name);
    }
}
