<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Card;
use App\Models\Country;
use App\Models\DepositProduct;
use App\Models\PaymentSystem;
use App\Models\Review;
use App\Models\ServicePackage;
use App\Models\User;
use App\Services\Exchange\DataExchange;
use App\Services\Exchange\ImportOptions;
use App\Services\Import\DepositImporter;
use App\Services\Ratings\RatingBoard;
use App\Services\Reviews\ReviewFlags;
use App\Services\Reviews\ReviewStats;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A90–A93 · Народный рейтинг любых предметов: отзывы о банке, вкладе, карте, пакете, МПС; лента, рейтинг вида, жалобы, модерация. */
class PeopleRatingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
        app(DepositImporter::class)->import(base_path('tests/fixtures/deposits-matrix.xlsx'), 'deposits.xlsx', sheets: ['Лист2']);
        $ex = app(DataExchange::class);
        $ex->import($ex->parse(file_get_contents(base_path('tests/fixtures/cards-demo.json')), 'json'), ImportOptions::fromArray([]));
        $ex->import($ex->parse(file_get_contents(base_path('tests/fixtures/loans-demo.json')), 'json'), ImportOptions::fromArray([])); // A94
    }

    private function body(): string
    {
        return str_repeat('Пользуюсь давно, всё понятно и быстро. ', 4);
    }

    private function review($target, int $score, string $status = 'approved', array $extra = []): Review
    {
        $type = \App\Services\Reviews\ReviewTargets::typeOf($target);

        return Review::create([
            'user_id' => User::factory()->create()->id, 'reviewable_type' => $type, 'reviewable_id' => $target->id,
            'score' => $score, 'title' => 'Отзыв', 'body' => $this->body(), 'status' => $status,
            'published_at' => $status === 'approved' ? now() : null,
        ] + $extra);
    }

    private function fresh(): void
    {
        app()->forgetScopedInstances();
    }

    public function test_migration_moves_old_reviews_to_targets_and_back(): void
    {
        $migration = require database_path('migrations/2026_11_29_009000_make_reviews_polymorphic.php');
        $migration->down();

        $bank = Bank::where('code', 'FFIN')->sole();
        $product = DepositProduct::where('bank_id', $bank->id)->first();
        $u1 = User::factory()->create();
        $u2 = User::factory()->create();
        DB::table('reviews')->insert([
            ['user_id' => $u1->id, 'bank_id' => $bank->id, 'deposit_product_id' => null, 'score' => 5, 'title' => 'a', 'body' => 'b', 'status' => 'approved'],
            ['user_id' => $u2->id, 'bank_id' => $bank->id, 'deposit_product_id' => $product->id, 'score' => 3, 'title' => 'a', 'body' => 'b', 'status' => 'approved'],
        ]);

        $migration->up();
        $rows = DB::table('reviews')->orderBy('user_id')->get();
        $this->assertSame(['bank', 'deposit'], $rows->pluck('reviewable_type')->all());
        $this->assertSame([$bank->id, $product->id], $rows->pluck('reviewable_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([$bank->country_id, $bank->country_id], $rows->pluck('country_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([$bank->id, $bank->id], $rows->pluck('bank_id')->map(fn ($v) => (int) $v)->all());
        // тот же пользователь может оценить банк и его вклад
        Review::create(['user_id' => $u1->id, 'reviewable_type' => 'deposit', 'reviewable_id' => $product->id, 'score' => 4, 'title' => 'a', 'body' => 'b']);
        $this->assertSame(3, Review::count());
    }

    public function test_review_of_any_target_fills_bank_and_country_and_feeds_bank_rating(): void
    {
        $card = Card::query()->with('bank')->firstOrFail();
        $package = ServicePackage::query()->firstOrFail();
        $visa = PaymentSystem::where('code', 'VISA')->sole();

        $r = $this->review($card, 5, extra: ['criteria' => ['cashback' => 5, 'fees' => 3], 'recommend' => true]);
        $this->assertSame($card->bank_id, $r->bank_id);
        $this->assertSame($card->bank->country_id, $r->country_id);
        $this->review($package, 4);
        $ps = $this->review($visa, 2, extra: ['recommend' => false]);
        $this->assertNull($ps->bank_id);
        $this->assertSame(Country::where('code', 'KZ')->value('id'), $ps->country_id); // страна витрины

        $stats = app(ReviewStats::class);
        $this->assertSame(1, $stats->for($card)['count']);
        $this->assertSame(['Кешбэк и бонусы' => 5.0, 'Обслуживание и комиссии' => 3.0], $stats->for($card)['criteria']);
        $this->assertSame(100, $stats->for($card)['recommend']);
        // в рейтинг банка входят отзывы о его карте и пакете (если пакет того же банка)
        $expected = $package->bank_id === $card->bank_id ? 2 : 1;
        $this->assertSame($expected, $stats->for($card->bank)['count']);
        $this->assertSame($expected, app(RatingBoard::class)->for($card->bank)->people['count']);
        $this->assertSame(0, $stats->for($visa)['recommend']);
    }

    public function test_product_pages_show_reviews_and_forms(): void
    {
        $card = Card::query()->firstOrFail();
        $this->review($card, 5, extra: ['pros' => 'Быстрый кешбэк', 'cons' => 'Дорогое обслуживание']);
        $this->review($card, 1, 'pending');

        $this->get('/cards/'.$card->slug)->assertOk()
            ->assertSee('Отзывы о карте')->assertSee('Быстрый кешбэк')->assertSee('Дорогое обслуживание')->assertSee('Оцените карту')
            ->assertSee('1 отзыв');
        $deposit = DepositProduct::query()->firstOrFail();
        $this->get('/deposits/'.$deposit->slug)->assertOk()->assertSee('Оцените вклад')->assertSee('Оставить первый отзыв');
        $this->get('/packages/'.ServicePackage::query()->firstOrFail()->slug)->assertOk()->assertSee('Отзывы о пакете');
        $this->get('/payment-systems/'.PaymentSystem::where('code', 'VISA')->value('slug'))->assertOk()->assertSee('Оцените платёжную систему');

        // страница банка: отзыв о карте виден с подписью продукта, вкладка «Карты»
        $bank = $card->bank;
        $this->review($bank, 4);
        $res = $this->get('/banks/'.$bank->slug)->assertOk()->assertSee('О банке')->assertSee($card->name);
        $this->assertSame(2, $res->viewData('reviews')->total());
        $this->assertSame(1, $this->get('/banks/'.$bank->slug.'?about=card')->viewData('reviews')->total());
    }

    public function test_submit_review_about_product_with_details_goes_to_moderation(): void
    {
        $user = User::factory()->create(['created_at' => now()->subMonth()]);
        $card = Card::query()->firstOrFail();

        $this->actingAs($user)->post('/reviews/card/'.$card->slug, [
            'score' => 4, 'title' => 'Хорошая карта', 'body' => $this->body(), 'pros' => 'Кешбэк', 'cons' => 'Комиссия',
            'recommend' => '1', 'usage' => '1y', 'criteria' => ['cashback' => 5, 'app' => 4, 'unknown' => 5],
        ])->assertRedirect('/cards/'.$card->slug.'#review-form');

        $r = Review::sole();
        $this->assertSame(['card', $card->id, 'pending'], [$r->reviewable_type, $r->reviewable_id, $r->status]);
        $this->assertSame(['cashback' => 5, 'app' => 4], $r->criteria);
        $this->assertTrue($r->recommend);
        $this->assertSame('до года', $r->usageLabel());
        $this->assertNull($r->flags);

        // повтор — правка того же отзыва; неизвестный вид и чужой адрес — 404
        $this->actingAs($user)->post('/reviews/card/'.$card->slug, ['score' => 2, 'title' => 'Передумал', 'body' => $this->body()]);
        $this->assertSame(1, Review::count());
        $this->assertSame(2, Review::sole()->score);
        $this->actingAs($user)->post('/reviews/card/nope', ['score' => 2, 'title' => 'x', 'body' => $this->body()])->assertNotFound();
        $this->actingAs($user)->post('/reviews/mortgage/x', [])->assertMethodNotAllowed(); // вида «mortgage» нет — маршрут не подходит
        $card->update(['is_active' => false]);
        $this->actingAs($user)->post('/reviews/card/'.$card->slug, ['score' => 2, 'title' => 'Передумал', 'body' => $this->body()])->assertNotFound();

        // форма банка с выбором продукта ведёт на адрес продукта
        $this->post('/logout');
        $bank = Bank::where('code', 'FFIN')->sole();
        $this->actingAs($user)->get('/banks/'.$bank->slug)->assertSee(route('reviews.save', ['deposit', $bank->depositProducts()->first()->slug]), false);
    }

    public function test_flags_hint_moderator(): void
    {
        $newbie = User::factory()->create();
        $r = new Review(['title' => 'ЗВОНИТЕ', 'body' => 'ЭТО ЛУЧШИЙ БАНК НА СВЕТЕ, ЗВОНИТЕ +7 701 123 45 67, карта 4400 1234 5678 9012 сука', 'ip' => '1.1.1.1']);
        $r->user_id = $newbie->id;
        $r->setRelation('user', $newbie);
        $flags = ReviewFlags::detect($r);
        foreach (['contacts', 'card_number', 'profanity', 'caps', 'new_account'] as $f) {
            $this->assertContains($f, $flags);
        }
        $ok = new Review(['title' => 'Нормально', 'body' => 'Вклад на 100 000 000 тенге под 16,5% годовых, открывал в приложении.']);
        $ok->setRelation('user', User::factory()->create(['created_at' => now()->subYear()]));
        $this->assertSame([], ReviewFlags::detect($ok));
    }

    public function test_reports_return_review_to_moderation_after_threshold(): void
    {
        $r = $this->review(Bank::where('code', 'FFIN')->sole(), 5);
        $author = $r->user;
        $this->actingAs($author)->post('/reviews/'.$r->id.'/report', ['reason' => 'spam']);
        $this->assertSame(0, $r->fresh()->reports); // на свой отзыв не жалуются

        foreach (range(1, 3) as $i) {
            $u = User::factory()->create();
            $this->actingAs($u)->post('/reviews/'.$r->id.'/report', ['reason' => 'fake', 'note' => 'накрутка'])->assertRedirect();
            $this->actingAs($u)->post('/reviews/'.$r->id.'/report', ['reason' => 'fake']); // второй раз не считается
            if ($i < 3) {
                $this->assertSame('approved', $r->fresh()->status);
            }
        }
        $r->refresh();
        $this->assertSame([3, 'pending'], [$r->reports, $r->status]);
        $this->assertContains('reported', $r->flags);

        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/reviews?status=reported')->assertOk()->assertSee('Жалобы читателей · 3')->assertSee('накрутка');
        $this->actingAs($admin)->put('/admin/reviews/'.$r->id, ['action' => 'approve']);
        $r->refresh();
        $this->assertSame(['approved', 0], [$r->status, $r->reports]);
        $this->assertNotContains('reported', (array) $r->flags);
    }

    public function test_admin_filters_edits_and_bulk_moderates(): void
    {
        $card = Card::query()->firstOrFail();
        $a = $this->review($card, 5, 'pending');
        $b = $this->review(Bank::where('code', 'FFIN')->sole(), 2, 'pending', ['flags' => ['contacts']]);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/reviews')->assertOk()->assertSee($card->name)->assertSee('ссылки или контакты');
        $this->assertSame(1, $this->actingAs($admin)->get('/admin/reviews?type=card')->viewData('reviews')->total());
        $this->assertSame(1, $this->actingAs($admin)->get('/admin/reviews?flagged=1')->viewData('reviews')->total());

        $this->actingAs($admin)->put('/admin/reviews/'.$a->id, ['action' => 'edit', 'title' => 'Поправлено', 'body' => 'Текст без телефона']);
        $this->assertTrue($a->fresh()->edited_by_moderator);
        $this->assertSame('Поправлено', $a->fresh()->title);

        $this->actingAs($admin)->post('/admin/reviews/bulk', ['ids' => [$a->id, $b->id], 'action' => 'reject'])->assertSessionHasErrors('reject_reason');
        $this->actingAs($admin)->post('/admin/reviews/bulk', ['ids' => [$a->id, $b->id], 'action' => 'reject', 'reject_reason' => Review::REJECT_REASONS[1]]);
        $this->assertSame(['rejected', 'rejected'], [$a->fresh()->status, $b->fresh()->status]);
        $this->actingAs($admin)->post('/admin/reviews/bulk', ['ids' => [$a->id], 'action' => 'approve']);
        $this->assertSame('approved', $a->fresh()->status);
        $this->actingAs($admin)->get('/cards/'.$card->slug)->assertSee('поправлен модератором');

        // сотрудник другой страны не видит и не трогает отзывы Казахстана
        $uz = Country::create(['code' => 'UZ', 'name' => 'Узбекистан', 'currency' => 'UZS', 'is_active' => true]);
        $editor = User::factory()->create(['role' => 'editor']);
        $editor->forceFill(['admin_countries' => [$uz->id]])->save();
        $this->assertSame(0, $this->actingAs($editor)->get('/admin/reviews?status=approved')->viewData('reviews')->total());
        $this->actingAs($editor)->put('/admin/reviews/'.$a->id, ['action' => 'reject', 'reject_reason' => 'x'])->assertNotFound();
        $this->actingAs($editor)->post('/admin/reviews/bulk', ['ids' => [$a->id], 'action' => 'delete']);
        $this->assertNotNull($a->fresh());
    }

    public function test_feed_board_and_ratings_page(): void
    {
        $cards = Card::query()->take(2)->get();
        $this->review($cards[0], 5);
        $this->review($cards[0], 5);
        $this->review($cards[1], 3);
        $this->review(Bank::where('code', 'FFIN')->sole(), 4);
        $this->review(Bank::where('code', 'FFIN')->sole(), 1, 'pending');

        $res = $this->get('/reviews')->assertOk()->assertSee('Отзывы клиентов');
        $this->assertSame(4, $res->viewData('total'));
        $this->assertSame(3, $this->get('/reviews?type=card')->viewData('reviews')->total());
        $this->assertSame(2, $this->get('/reviews?score=5')->viewData('reviews')->total());

        $rows = $this->get('/ratings/people/card')->assertOk()->assertSee('Народный рейтинг')->viewData('rows');
        $this->assertSame([$cards[0]->id, $cards[1]->id], $rows->map(fn ($r) => $r['model']->id)->all());
        $this->get('/ratings/people/mortgage')->assertNotFound();
        $this->get('/ratings')->assertOk()->assertSee('Что хвалят клиенты')->assertSee($cards[0]->name);

        // виджет главной «Свежие отзывы» — в наборе по умолчанию
        $this->get('/')->assertOk()->assertSee('Свежие отзывы');
        // отзывы другой страны не видны в ленте
        $uz = Country::create(['code' => 'UZ', 'name' => 'Узбекистан', 'currency' => 'UZS', 'is_active' => true]);
        Review::query()->update(['country_id' => $uz->id]);
        $this->fresh();
        $this->assertSame(0, $this->get('/reviews')->viewData('total'));
    }

    /** A94 · Кредит — такой же предмет отзыва: страница, форма с критериями кредита, рейтинг вида, банк и его рейтинг. */
    public function test_loans_are_reviewable(): void
    {
        $loan = \App\Models\Loan::query()->where('is_active', true)->with('bank')->firstOrFail();
        $this->get('/loans/'.$loan->slug)->assertOk()->assertSee('Оцените кредит')->assertSee('Оставить первый отзыв');

        $user = User::factory()->create(['created_at' => now()->subYear()]);
        $this->actingAs($user)->get('/loans/'.$loan->slug)->assertSee('Одобрение и выдача'); // критерии кредита в форме
        $this->actingAs($user)->post('/reviews/loan/'.$loan->slug, [
            'score' => 5, 'title' => 'Одобрили за час', 'body' => $this->body(), 'criteria' => ['approval' => 5, 'rate' => 3],
        ])->assertRedirect('/loans/'.$loan->slug.'#review-form');
        $r = Review::sole();
        $this->assertSame([$loan->bank_id, $loan->bank->country_id], [$r->bank_id, $r->country_id]);
        $r->update(['status' => 'approved', 'published_at' => now()]);
        $this->fresh();

        $this->get('/loans/'.$loan->slug)->assertOk()->assertSee('Отзывы о кредите')->assertSee('Одобрили за час');
        $this->assertSame([$loan->id], $this->get('/ratings/people/loan')->assertOk()->viewData('rows')->map(fn ($x) => $x['model']->id)->all());
        $this->assertSame(1, app(ReviewStats::class)->for($loan->bank)['count']);
        $this->get('/banks/'.$loan->bank->slug)->assertOk()->assertSee(route('reviews.save', ['loan', $loan->slug]), false);
        $this->get('/ratings')->assertOk()->assertSee($loan->name);
    }
}
