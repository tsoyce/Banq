<?php

namespace Tests\Feature;

use App\Models\CardTier;
use App\Models\PaymentSystem;
use App\Support\Reference\CardTierLadders;
use Database\Seeders\PaymentSystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A220 · Полные линейки уровней карт, ранг без потолка, синхронизация без дублей, страница системы. */
class CardTierLadderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    public function test_visa_and_mastercard_ladders_follow_the_requested_order(): void
    {
        $visa = PaymentSystem::where('code', 'VISA')->first();
        $names = $visa->tiers()->where('segment', '!=', 'business')->orderBy('level')->pluck('name')->all();
        $this->assertSame(['Visa Instant', 'Visa Electron', 'Visa Classic', 'Visa Rewards', 'Visa Gold', 'Visa Platinum', 'Visa Signature',
            'Visa Infinite', 'Visa Infinite Privilege', 'Visa Infinite Private'], $names);
        $this->assertSame(10, $visa->tiers()->where('code', 'infinite_private')->value('level')); // больше шести

        $mc = PaymentSystem::where('code', 'MASTERCARD')->first();
        $this->assertSame(['Mastercard Maestro', 'Mastercard Standard', 'Mastercard Gold', 'Mastercard Titanium', 'Mastercard Platinum', 'Mastercard World',
            'Mastercard World Black Edition', 'Mastercard World Elite', 'Mastercard World Legend'],
            $mc->tiers()->where('segment', '!=', 'business')->orderBy('level')->pluck('name')->all());
        // у бизнеса своя лестница с первого места
        $this->assertSame(1, $mc->tiers()->where('code', 'business')->value('level'));
        $this->assertNotEmpty(CardTierLadders::for('MIR'));
    }

    public function test_sync_adds_missing_keeps_admin_edits_and_does_not_duplicate(): void
    {
        $visa = PaymentSystem::where('code', 'VISA')->first();
        // как на боевом: старый набор (6 уровней, шкала 1–6) + уровень, добавленный админом под своим кодом
        CardTier::where('payment_system_id', $visa->id)->whereNotIn('code', ['classic', 'gold', 'platinum', 'signature', 'infinite', 'business'])->delete();
        DB::table('card_tiers')->where('payment_system_id', $visa->id)->where('code', 'gold')->update(['level' => 2, 'privileges' => json_encode(['Своя привилегия'])]);
        DB::table('card_tiers')->where('payment_system_id', $visa->id)->where('code', 'classic')->update(['badge' => null, 'privileges' => json_encode(['Бесконтактная оплата', 'Оплата в интернете с 3-D Secure', 'Токенизация в мобильных кошельках'], JSON_UNESCAPED_UNICODE)]);
        CardTier::create(['payment_system_id' => $visa->id, 'name' => 'Visa Instant', 'level' => 1, 'segment' => 'mass', 'description' => 'Неименная карта.']);
        $before = CardTier::count();

        PaymentSystemSeeder::syncTiers();
        PaymentSystemSeeder::syncTiers();

        $tiers = $visa->tiers()->get()->keyBy('code');
        $this->assertSame(1, $visa->tiers()->where('name', 'Visa Instant')->count());
        $this->assertSame('Неименная карта.', $visa->tiers()->where('name', 'Visa Instant')->value('description'));
        $this->assertSame(['Своя привилегия'], $tiers['gold']->privileges);                // правка админа цела
        $this->assertSame(5, $tiers['gold']->level);                                         // место пересчитано
        $this->assertContains(CardTierLadders::EMERGENCY, $tiers['classic']->privileges);  // прежний набор сидера заменён
        $this->assertStringContainsString('visa-classic', (string) $tiers['classic']->badge);
        $this->assertStringContainsString('visa.com.kz', (string) $tiers['classic']->sourceUrl());
        $this->assertGreaterThan($before, CardTier::count());
        $this->assertSame(CardTier::count(), CardTier::query()->distinct()->count('slug'));
    }

    public function test_page_shows_ladder_matrix_and_hides_zero_metrics(): void
    {
        $html = $this->get(route('payment-systems.show', PaymentSystem::where('code', 'MASTERCARD')->first()))->assertOk()->getContent();

        $this->assertStringContainsString('tier-matrix', $html);
        $this->assertStringContainsString('World Legend', $html);
        $this->assertStringContainsString('без лимита', $html);              // подробность привилегии — в ячейке матрицы
        $this->assertStringContainsString('mastercard.com', $html);          // источник
        $this->assertStringNotContainsString('из 6', $html);
        $this->assertStringNotContainsString('Карт в каталоге', $html);      // карт нет — цифру не показываем
        $this->assertStringNotContainsString('От базового до топового', $html);
    }

    /** A223 · значки серии Infinite — свои файлы, они есть в public */
    public function test_visa_infinite_series_badges_are_local_files(): void
    {
        $visa = PaymentSystem::where('code', 'VISA')->first();
        foreach (['infinite', 'infinite_privilege', 'infinite_private'] as $code) {
            $badge = $visa->tiers()->where('code', $code)->value('badge');
            $this->assertStringStartsWith('/images/tiers/', $badge);
            $this->assertFileExists(public_path($badge));
        }
        $this->assertStringContainsString('/images/tiers/visa-infinite-privilege.webp', $this->get(route('payment-systems.show', $visa))->getContent());
    }
}
