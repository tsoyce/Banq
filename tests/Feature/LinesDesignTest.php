<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Card;
use App\Models\DepositProduct;
use App\Models\Post;
use App\Models\Widget;
use App\Support\LineArt;
use App\Support\Market;
use App\Widgets\WidgetRegistry;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A614–A620 · Рисунки линиями, лучшая ставка по срокам, каталог вкладов с суммой и сроком, карты с выбранным числом. */
class LinesDesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
    }

    /** @param array<int, array{0: float, 1: float}> $rates срок => [ставка, ГЭСВ] */
    private function deposit(string $bank, string $name, array $rates, array $attrs = []): DepositProduct
    {
        $p = DepositProduct::create($attrs + ['bank_id' => Bank::where('code', $bank)->value('id'), 'type' => 'term', 'name' => $name, 'slug' => slug($bank.'-'.$name), 'is_active' => true]);
        foreach ($rates as $m => [$rate, $eff]) {
            $p->rates()->create(['currency' => 'KZT', 'term_months' => $m, 'rate' => $rate, 'effective_rate' => $eff, 'valid_from' => today()]);
        }

        return $p;
    }

    public function test_every_mask_named_in_php_is_drawn_in_js(): void
    {
        preg_match_all('/^    (\w+): \'/m', file_get_contents(resource_path('js/line-masks.js')), $m);
        $r = new \ReflectionClass(LineArt::class);
        $used = array_unique([...array_keys($r->getConstant('WORDS')), ...array_values($r->getConstant('SECTIONS')), 'ta']);
        $this->assertSame([], array_values(array_diff($used, $m[1])), 'силуэта нет в line-masks.js');
    }

    public function test_cover_without_image_is_drawn_by_topic(): void
    {
        $this->assertSame('split', LineArt::forText('Почему я не держу все деньги в одном банке'));
        $this->assertSame('five', LineArt::forText('Как выбрать вклад: пять вопросов'));
        $this->assertNull(LineArt::forText('Без темы'));

        Post::create(['title' => 'Ставки в ноябре', 'slug' => 'rates', 'status' => 'published', 'published_at' => now()->subHour(), 'kind' => 'article', 'body' => '<p>Текст</p>']);
        $this->get('/blog')->assertOk()->assertSee('data-lines="bars"', false)->assertDontSee('post-cover-glyph', false);
        Post::query()->update(['cover' => '/uploads/x.png']);
        $this->get('/blog')->assertOk()->assertDontSee('data-lines="bars"', false)->assertSee('/uploads/x.png', false);
    }

    public function test_best_rates_are_kept_apart_by_term(): void
    {
        $short = $this->deposit('FFIN', 'Короткий', [3 => [18, 19.5], 12 => [15, 16]]);
        $year = $this->deposit('HSBK', 'Годовой', [12 => [15.5, 16.6]]);
        $this->deposit('BCC', 'Только большой', [3 => [20, 22]], ['min_amount' => 50_000_000]); // миллион туда не положить

        $by = app(Market::class)->byTerm();
        $this->assertSame([3, 12], array_keys($by));
        $this->assertTrue($by[3]->first()->product->is($short));
        $this->assertTrue($by[12]->first()->product->is($year));

        $this->get('/')->assertOk()->assertSee('best-rate', false)->assertSee('19,50')->assertSee('Сколько принесёт')
            ->assertSee(route('deposits.show', $year), false);
    }

    public function test_catalog_opens_with_a_year_and_a_million(): void
    {
        $short = $this->deposit('FFIN', 'Короткий', [3 => [18, 19.5]]);
        $year = $this->deposit('HSBK', 'Годовой', [3 => [14, 14.9], 12 => [15.5, 16.6]]);
        $names = fn ($res) => $res->assertOk()->viewData('offers')->map(fn ($o) => $o->product->name)->all();

        $res = $this->get('/deposits');
        $this->assertSame(['Годовой'], $names($res), 'трёхмесячная ставка не выдаёт себя за годовую');
        $this->assertEqualsWithDelta(166_000, $res->viewData('offers')->first()->income, 0.01);
        $res->assertSee('Ещё 1 вклад')->assertSee('Больше всего принесёт');
        $this->assertSame(0, $res->viewData('filters')->activeCount());
        $this->assertSame([3, 12], array_keys($res->viewData('offers')->first()->terms));

        $this->assertSame(['Короткий', 'Годовой'], $names($this->get('/deposits?term=3')));
        $all = $this->get('/deposits?term=all');
        $this->assertSame(['Короткий', 'Годовой'], $names($all));
        $all->assertSee('Самая высокая ставка')->assertDontSee('По доходу');
        $this->assertSame(['term' => 'all', 'online' => 1], $all->viewData('filters')->query(['online' => 1]));
        $this->assertSame(['term' => 3], $this->get('/deposits?term=3&amount=1000000')->viewData('filters')->query());

        // страница банка показывает все вклады, сроки не подставляются
        $this->get(route('banks.show', $short->bank))->assertOk()->assertSee('Короткий')->assertSee('19,50%');
    }

    public function test_compare_uses_rates_of_one_term(): void
    {
        $a = $this->deposit('FFIN', 'Первый', [3 => [18, 19.5], 12 => [15, 16]]);
        $b = $this->deposit('HSBK', 'Второй', [6 => [16, 17], 12 => [15.5, 16.6]]);
        $res = $this->get('/deposits/compare?ids='.$a->id.','.$b->id)->assertOk()->assertSee('depositCompare(', false);
        $this->assertSame([12, 12], $res->viewData('columns')->map(fn ($c) => $c['rate']->term_months)->all());
        $this->assertSame([3, 6, 12], $res->viewData('termList'));
        $this->assertSame([3, null], $this->get('/deposits/compare?term=3&ids='.$a->id.','.$b->id)->viewData('columns')->map(fn ($c) => $c['rate']?->term_months)->all());
    }

    public function test_cards_show_the_chosen_number(): void
    {
        $bank = Bank::where('code', 'BCC')->value('id');
        foreach ([['Кэш', 10, 5000, 100_000], ['Бесплатная', 1, 0, 2_000_000]] as [$name, $cb, $fee, $cash]) {
            Card::create(['bank_id' => $bank, 'name' => $name, 'slug' => slug($name), 'kind' => 'debit', 'audience' => 'personal', 'is_active' => true,
                'cashback_max' => $cb, 'annual_fee' => $fee, 'free_cash_limit' => $cash]);
        }
        $first = fn (string $sort) => $this->get('/cards?sort='.$sort, ['X-Partial' => 'results'])->assertOk();
        $this->assertSame('Кэш', $first('cashback')->assertSee('data-lines="t:10%"', false)->viewData('offers')->first()->card->name);
        $this->assertSame('Бесплатная', $first('fee')->assertSee('data-lines="t:0 ₸"', false)->viewData('offers')->first()->card->name);
        $this->assertSame('Бесплатная', $first('cash')->assertSee('data-lines="t:2 млн"', false)->viewData('offers')->first()->card->name);

        // чисел нет ни у кого — переключатель их не предлагает
        $this->get('/cards')->assertOk()->assertSee('В карте важнее всего')->assertSee('Наличные без комиссии')->assertDontSee('Процент на остаток');
    }

    public function test_home_migration_moves_only_untouched_layout(): void
    {
        $m = require database_path('migrations/2027_01_01_010000_rearrange_home_widgets.php');
        $old = ['home_top' => ['hero', 'author', 'pulse'], 'home_aside' => ['fx', 'trending', 'reviews', 'ad', 'actions', 'calc', 'tags']];
        $fill = function () use ($old) {
            Widget::query()->delete();
            foreach ($old as $area => $types) {
                foreach ($types as $i => $t) {
                    Widget::create(['area' => $area, 'type' => $t, 'sort' => $i, 'settings' => []]);
                }
            }
        };

        $fill();
        $m->up();
        $reg = app(WidgetRegistry::class);
        $this->assertNull($reg->stored('home_top'));
        $this->assertSame(10, Widget::query()->count(), 'прежние строки отложены, а не удалены');
        $m->down();
        $this->assertSame($old['home_top'], $reg->stored('home_top')->pluck('type')->all());

        // главную меняли руками — остаётся как есть, новая зона выключена
        $fill();
        Widget::query()->where('type', 'pulse')->update(['is_active' => false]);
        $m->up();
        $this->assertSame($old['home_top'], $reg->stored('home_top')->pluck('type')->all());
        $this->assertSame([], $reg->for('home_bottom'));
    }
}
