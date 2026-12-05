<?php

namespace Tests\Feature;

use App\Models\AuthorRating;
use App\Models\Bank;
use App\Models\Card;
use App\Models\CardTier;
use App\Models\Perk;
use App\Models\Post;
use App\Models\ServicePackage;
use App\Models\Widget;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A290–A299 · Авторские рейтинги с критериями и плюшки (бизнес-залы, страховки) со связями. */
class AuthorRatingsPerksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
    }

    private function digital(): AuthorRating
    {
        return AuthorRating::where('slug', 'digital-banks')->firstOrFail();
    }

    public function test_digital_rating_draft_is_seeded_and_hidden(): void
    {
        $r = $this->digital();
        $this->assertSame('draft', $r->status);
        $this->assertSame(['app', 'web', 'onboarding', 'payments', 'support'], array_column($r->criteriaList(), 'key'));
        $this->assertSame(30, $r->weightShare('app'));
        $this->get('/ratings/author/digital-banks')->assertNotFound();
        $this->actingAs($this->admin())->get('/ratings/author/digital-banks')->assertOk()->assertSee('Черновик');
    }

    public function test_weighted_score_skips_empty_criteria(): void
    {
        $r = $this->digital();
        $this->assertNull($r->score([]));
        $this->assertSame(8.0, $r->score(['app' => 8]));
        // (10×3 + 6×2) / 5 = 8,4; балл выше шкалы обрезается
        $this->assertSame(8.4, $r->score(['app' => 10, 'web' => 6]));
        $this->assertSame(8.4, $r->score(['app' => 15, 'web' => 6, 'support' => '']));
    }

    public function test_admin_scores_grid_saves_ranks_and_publishes(): void
    {
        $admin = $this->admin();
        $r = $this->digital();
        $halyk = Bank::where('code', 'HSBK')->firstOrFail();
        $bcc = Bank::where('code', 'BCC')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.author-ratings.scores', $r))->assertOk()->assertSee('ratingGrid', false);
        $this->put(route('admin.author-ratings.scores.save', $r), ['rows' => [
            ['key' => 'bank:'.$bcc->slug, 'scores' => ['app' => 7, 'web' => 7], 'verdict' => 'Ровно', 'pros' => "Быстро\nУдобно", 'cons' => ''],
            ['key' => 'bank:'.$halyk->slug, 'scores' => ['app' => 9, 'web' => 8, 'support' => 10]],
            ['key' => 'card:nope', 'scores' => ['app' => 1]], // чужой вид — пропускается
        ]])->assertRedirect()->assertSessionHas('status', 'Оценки сохранены: 2, не найдено: 1');

        $ranked = $r->fresh()->ranked();
        $this->assertSame([$halyk->id, $bcc->id], $ranked->pluck('rateable_id')->all());
        $this->assertSame([1, 2], $ranked->pluck('place')->all());
        $this->assertSame(['Быстро', 'Удобно'], $ranked[1]->pros);

        // строка, которой нет в форме, удаляется
        $this->put(route('admin.author-ratings.scores.save', $r), ['rows' => [['key' => 'bank:'.$halyk->slug, 'scores' => ['app' => 9]]]]);
        $this->assertSame(1, $r->entries()->count());
        $this->put(route('admin.author-ratings.scores.save', $r), ['rows' => [['key' => 'bank:'.$halyk->slug, 'scores' => ['app' => 11]]]])->assertSessionHasErrors();

        // публикация: страница, список, блок на странице банка, раздел на /ratings
        $this->put(route('admin.author-ratings.update', $r), ['title' => 'Цифровизация банков', 'subject' => 'bank', 'scale' => 10, 'status' => 'published',
            'criteria' => [['key' => 'app', 'label' => 'Приложение', 'weight' => 1], ['label' => 'Новый критерий', 'weight' => 2]]])->assertRedirect();
        $r->refresh();
        $this->assertNotNull($r->published_at);
        $this->assertSame(['app', 'novyy_kriteriy'], array_column($r->criteriaList(), 'key'));
        $this->assertSame('Приложение', $r->criteriaList()[0]['label']); // переименование не сбрасывает баллы
        $this->assertEquals(9.0, $r->entries()->value('total'));

        auth()->logout();
        $this->get('/ratings/author/digital-banks')->assertOk()->assertSee('Цифровизация банков')->assertSee($halyk->displayName())->assertSee('score-chip', false);
        $this->get('/ratings/author')->assertOk()->assertSee('Цифровизация банков');
        $this->get('/ratings')->assertOk()->assertSee('Мои рейтинги')->assertSee(route('ratings.author.show', $r), false);
        $this->get(route('banks.show', $halyk))->assertOk()->assertSee('В авторских рейтингах')->assertSee('1 место из 1');
    }

    public function test_subject_is_locked_once_rated_and_admin_can_create(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.author-ratings.index'))->assertOk()->assertSee('Цифровизация банков');
        $this->get(route('admin.author-ratings.create'))->assertOk();
        $this->post(route('admin.author-ratings.store'), ['title' => 'Карты для путешествий', 'subject' => 'card', 'scale' => 100, 'status' => 'draft',
            'criteria' => [['label' => 'Залы', 'weight' => 3]]])->assertRedirect();
        $r = AuthorRating::where('slug', 'karty-dlya-puteshestviy')->firstOrFail();
        $this->assertSame(100, $r->scale);
        $this->assertSame(87.0, $r->score(['zaly' => 86.6]));

        $digital = $this->digital();
        $digital->entries()->create(['rateable_type' => 'bank', 'rateable_id' => Bank::first()->id, 'scores' => ['app' => 5], 'total' => 5]);
        $this->put(route('admin.author-ratings.update', $digital), ['title' => 'X', 'subject' => 'card', 'scale' => 10, 'status' => 'draft',
            'criteria' => [['label' => 'A']]])->assertSessionHasErrors('subject');
    }

    public function test_perk_links_show_on_card_bank_tier_and_perk_page(): void
    {
        $admin = $this->admin();
        $bank = Bank::where('code', 'HSBK')->firstOrFail();
        $card = Card::create(['bank_id' => $bank->id, 'kind' => 'debit', 'name' => 'Halyk Infinite', 'slug' => 'halyk-infinite', 'is_active' => true]);
        $tier = CardTier::where('slug', 'visa-infinite')->firstOrFail();
        $card->paymentSystems()->attach($tier->payment_system_id, ['card_tier_id' => $tier->id]);
        $package = ServicePackage::create(['bank_id' => $bank->id, 'name' => 'Premier', 'slug' => 'halyk-premier', 'is_active' => true]);

        // справочник в админке и создание через ресурс
        $this->actingAs($admin)->get(route('admin.resource.create', 'perks'))->assertOk()->assertSee('Priority Pass');
        $this->post(route('admin.resource.store', 'perks'), ['kind' => 'lounge', 'name' => 'Priority Pass', 'slug' => 'priority-pass', 'provider' => 'Collinson',
            'highlights' => "Гость платно\nПо всему миру", 'is_active' => 1])->assertRedirect();
        $pp = Perk::where('slug', 'priority-pass')->firstOrFail();
        $this->assertSame(['Гость платно', 'По всему миру'], $pp->highlights);
        $lk = Perk::create(['kind' => 'lounge', 'name' => 'LoungeKey', 'slug' => 'loungekey']);
        $ins = Perk::create(['kind' => 'insurance', 'name' => 'Страховка путешественника', 'slug' => 'travel-insurance']);

        $this->get(route('admin.resource.edit', ['perks', $pp->id]))->assertOk()->assertSee('perkLinks', false);
        $this->put(route('admin.perks.links', $pp), ['links' => [
            ['key' => 'card:halyk-infinite', 'visits' => 4, 'terms' => 'гость платно'],
            ['key' => 'package:halyk-premier', 'unlimited' => 1],
            ['key' => 'deposit:whatever'], // вклад плюшку не получает
        ]])->assertSessionHas('status', 'Где есть «Priority Pass»: 2, не найдено: 1');
        $this->put(route('admin.perks.links', $lk), ['links' => [['key' => 'card_tier:visa-infinite', 'unlimited' => 1]]]);
        $this->put(route('admin.perks.links', $ins), ['links' => [['key' => 'bank:'.$bank->slug]]]);
        auth()->logout();

        // карта: своя плюшка + через уровень; банк: своя + сводка по картам и пакетам
        $this->get(route('cards.show', $card))->assertOk()->assertSee('Priority Pass')->assertSee('4 прохода в год · гость платно')
            ->assertSee('LoungeKey')->assertSee('через уровень Visa Infinite');
        $this->get(route('banks.show', $bank))->assertOk()->assertSee('Страховка путешественника')->assertSee('у 1 карты');
        $this->get(route('packages.show', $package))->assertOk()->assertSee('безлимит');

        // страница плюшки и каталог
        $this->get(route('perks.show', $pp))->assertOk()->assertSee('Halyk Infinite')->assertSee('Premier')->assertSee('Гость платно');
        $this->get(route('perks.show', $lk))->assertOk()->assertSee('Visa Infinite')->assertSee('1 карта');
        $this->get('/perks')->assertOk()->assertSee('Priority Pass')->assertSee('Бизнес-залы');
        $this->get('/perks?kind=insurance')->assertOk()->assertSee('Страховка путешественника')->assertDontSee('/perks/loungekey');

        $pp->update(['is_active' => false]);
        $this->get(route('perks.show', $pp))->assertNotFound();
        $this->get(route('cards.show', $card))->assertDontSee('Priority Pass');
    }

    public function test_posts_link_to_perks_and_author_ratings(): void
    {
        $pp = Perk::create(['kind' => 'lounge', 'name' => 'Priority Pass', 'slug' => 'priority-pass']);
        $r = $this->digital();
        $r->update(['status' => 'published']);
        $post = Post::create(['title' => 'Как я хожу в залы', 'slug' => 'lounges', 'status' => 'published', 'published_at' => now()->subHour(), 'kind' => 'article']);
        $post->syncLinks(['perk:priority-pass', 'author_rating:digital-banks']);

        $this->assertSame(['perk:priority-pass', 'author_rating:digital-banks'], $post->linkKeys());
        $this->get(route('perks.show', $pp))->assertOk()->assertSee('Как я хожу в залы');
        $this->get(route('ratings.author.show', $r))->assertOk()->assertSee('Как я хожу в залы');
        $this->get(route('blog.show', $post))->assertOk()->assertSee('Плюшка')->assertSee('Авторский рейтинг');

        $this->actingAs($this->admin())->getJson(route('admin.blog.lookup', ['q' => 'Priority']))->assertOk()->assertJsonFragment(['key' => 'perk:priority-pass']);
    }

    public function test_menu_item_added_to_customised_sidebar_once(): void
    {
        Widget::query()->where('area', 'sidebar')->delete();
        foreach (['home', 'cards', 'loans', 'banks'] as $i => $k) {
            Widget::create(['area' => 'sidebar', 'type' => 'section', 'sort' => $i, 'settings' => ['key' => $k]]);
        }
        $m = require database_path('migrations/2026_12_05_010200_add_perks_menu_item.php');
        $m->up();
        $m->up();

        $this->assertSame(['home', 'cards', 'loans', 'perks', 'banks'], Widget::query()->where('area', 'sidebar')->orderBy('sort')->get()->map(fn ($w) => $w->settings['key'])->all());
    }
}
