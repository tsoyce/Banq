<?php

namespace Tests\Feature;

use App\Enums\CardAudience;
use App\Enums\LoanKind;
use App\Models\Loan;
use App\Models\Post;
use App\Services\Exchange\DataExchange;
use App\Services\Exchange\ImportOptions;
use App\Services\Loans\LoanMath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A80–A87 · Раздел «Кредиты»: математика, обмен данными, витрина с калькулятором, сравнение, админка, избранное, связи с журналом. */
class LoanCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
    }

    private function importDemo(): array
    {
        $ex = app(DataExchange::class);

        return $ex->import($ex->parse(file_get_contents(base_path('tests/fixtures/loans-demo.json')), 'json'), ImportOptions::fromArray([]))->toArray();
    }

    public function test_loan_math(): void
    {
        // 1 000 000 на 12 мес. под 12% — аннуитет 88 848,79
        $this->assertEqualsWithDelta(88848.79, LoanMath::annuity(1_000_000, 12, 12), 0.01);
        $this->assertEqualsWithDelta(66185.44, LoanMath::overpayment(1_000_000, 12, 12), 0.05);
        // дифференцированный: проценты P·i·(n+1)/2
        $this->assertEqualsWithDelta(65000, LoanMath::overpayment(1_000_000, 12, 12, 'differentiated'), 0.01);
        [$first, $last] = LoanMath::differentiated(1_000_000, 12, 12);
        $this->assertEqualsWithDelta(93333.33, $first, 0.01);
        $this->assertEqualsWithDelta(84166.67, $last, 0.01);
        $this->assertEqualsWithDelta(1000, LoanMath::annuity(12_000, 12, 0), 0.001);
        $s = LoanMath::schedule(1_000_000, 24, 12);
        $this->assertCount(2, $s);
        $this->assertEqualsWithDelta(1_000_000, $s[0]['principal'] + $s[1]['principal'], 0.01);
        $this->assertEqualsWithDelta(0, $s[1]['balance'], 0.01);
    }

    public function test_kind_labels_and_audience(): void
    {
        $this->assertSame(LoanKind::Mortgage, LoanKind::fromLabel('Ипотека'));
        $this->assertSame(LoanKind::Auto, LoanKind::fromLabel('автокредит'));
        $this->assertSame(LoanKind::WorkingCapital, LoanKind::fromLabel('на оборотные средства'));
        $this->assertSame(LoanKind::Refinance, LoanKind::fromLabel('Рефинансирование'));
        $this->assertSame(CardAudience::Business, LoanKind::Overdraft->audience());
        $this->assertSame('5 лет', Loan::months(60));
        $this->assertSame('1,5 года', Loan::months(18));
        $this->assertSame("5\u{00A0}млн\u{00A0}₸", money_short(5_000_000, '₸'));
        $this->assertSame("750\u{00A0}тыс\u{00A0}₸", money_short(750_000, '₸'));
        $this->assertSame("10\u{00A0}млн\u{00A0}₸", money_short(10_000_000, '₸'));
    }

    public function test_demo_bundle_imports_idempotently_and_roundtrips(): void
    {
        $r = $this->importDemo();
        $this->assertSame(0, $r['totals']['error'], json_encode($r['rows'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(5, Loan::count());
        $biz = Loan::where('slug', 'demo-ffin-business')->firstOrFail();
        $this->assertSame(LoanKind::WorkingCapital, $biz->kind);
        $this->assertSame(CardAudience::Business, $biz->audience, 'оборотный без audience — бизнесу');
        $this->assertSame('optional', $biz->collateral);
        $this->assertSame('required', Loan::where('slug', 'demo-bcc-mortgage')->value('collateral'));
        $this->assertSame(['KZT'], Loan::where('slug', 'demo-bcc-cash')->first()->currencies);

        $again = $this->importDemo();
        $this->assertSame(0, $again['totals']['created'] + $again['totals']['updated']);

        $ex = app(DataExchange::class);
        foreach (array_keys($ex->formats()) as $format) {
            $file = $ex->render($ex->export(['loans']), $format);
            $back = $ex->import($ex->parse($file, $format, 'loans'), ImportOptions::fromArray([]))->toArray();
            $this->assertSame(0, $back['totals']['created'] + $back['totals']['updated'] + $back['totals']['error'], $format.': '.json_encode(array_filter($back['rows'], fn ($x) => $x['action'] !== 'unchanged'), JSON_UNESCAPED_UNICODE));
        }

        // ставка «от» больше «до» — ошибка строки
        $bad = $ex->import(['loans' => [['slug' => 'demo-bcc-cash', 'rate_from' => 50]]], ImportOptions::fromArray([]))->toArray();
        $this->assertSame('error', $bad['rows'][0]['action']);
        $this->assertSame(['loans'], array_values(array_intersect(['loans'], app(\App\Services\Exchange\EntityRegistry::class)->keys())));
    }

    public function test_catalog_filters_and_calculator(): void
    {
        $this->importDemo();
        $this->get('/loans')->assertOk()->assertSee('Наличные Демо')->assertSee('Госипотека Демо')->assertDontSee('Оборот Демо')->assertSee('платёж в месяц');
        $this->get('/loans?audience=business')->assertOk()->assertSee('Оборот Демо')->assertDontSee('Наличные Демо');
        $this->get('/loans?kind[]=mortgage')->assertOk()->assertSee('Ипотека Демо')->assertDontSee('Онлайн-кредит Демо');
        $this->get('/loans?nocollateral=1&noincome=1')->assertOk()->assertSee('Онлайн-кредит Демо')->assertDontSee('Ипотека Демо');
        $this->get('/loans?program=1')->assertOk()->assertSee('Госипотека Демо')->assertDontSee('Наличные Демо');
        // сумма 6 млн — у онлайн-кредита максимум 5 млн, он скрыт; платёж считается
        $res = $this->get('/loans?kind[]=consumer&amount=6000000&term=36', ['X-Partial' => 'results'])->assertOk()->assertDontSee('<html', false)
            ->assertSee('Наличные Демо')->assertDontSee('Онлайн-кредит Демо');
        $pay = money_format(LoanMath::annuity(6_000_000, 36, 21.5), '₸');
        $res->assertSee($pay, false);
        // сортировка по ставке: госипотека 7% — первая
        $html = $this->get('/loans?sort=rate', ['X-Partial' => 'results'])->getContent();
        $this->assertLessThan(strpos($html, 'Ипотека Демо'), strpos($html, 'Госипотека Демо'));
    }

    public function test_loan_page_compare_bank_and_home(): void
    {
        $this->importDemo();
        $this->get('/loans/demo-bcc-mortgage')->assertOk()->assertSee('Платёж и переплата')->assertSee('Из чего оценка')->assertSee('приобретаемое жильё')
            ->assertSee('loanCalc', false);
        $this->get('/loans/demo-bcc-cash?amount=1000000&term=12&from=bank')->assertOk()->assertSee(money_format(LoanMath::annuity(1_000_000, 12, 21.5), '₸'), false);
        $ids = Loan::whereIn('slug', ['demo-bcc-cash', 'demo-ffin-cash'])->pluck('id')->join(',');
        $this->get('/compare/loans?ids='.$ids)->assertOk()->assertSee('Платёж в месяц')->assertSee('Наличные Демо')->assertSee('Онлайн-кредит Демо');
        $this->get('/compare')->assertOk()->assertSee('/compare/loans', false);
        $this->get('/banks/bcc')->assertOk()->assertSee('Кредиты BCC')->assertSee('Наличные Демо');
        $this->get('/')->assertOk()->assertSee(route('loans.index'), false);

        Loan::where('slug', 'demo-bcc-cash')->update(['is_active' => false]);
        $this->get('/loans/demo-bcc-cash')->assertNotFound();
    }

    public function test_empty_catalog_shows_soon(): void
    {
        $this->get('/loans')->assertOk()->assertSee('Кредиты банков скоро будут здесь');
    }

    public function test_admin_crud(): void
    {
        $this->importDemo();
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/loans')->assertOk()->assertSee('Наличные Демо');
        $this->actingAs($admin)->get('/admin/loans/create')->assertOk()->assertSee('Сумма и срок');
        $this->actingAs($admin)->get('/admin/loans?kind=mortgage')->assertOk()->assertSee('Госипотека Демо')->assertDontSee('Наличные Демо');
        $bank = Loan::first()->bank;
        $this->actingAs($admin)->post('/admin/loans', [
            'bank_id' => $bank->id, 'name' => 'Овердрафт Новый', 'kind' => 'overdraft', 'collateral' => 'none', 'repayment' => 'annuity',
            'rate_from' => '22', 'amount_max' => '10000000', 'term_max' => '12', 'features' => ['no_fees'],
        ])->assertRedirect();
        $l = Loan::where('name', 'Овердрафт Новый')->firstOrFail();
        $this->assertSame(CardAudience::Business, $l->audience, 'аудитория не выбрана — по виду');
        $this->assertStringStartsWith($bank->slug, $l->slug);
        $this->assertSame(['no_fees'], $l->features);
        $this->actingAs($admin)->get("/admin/loans/{$l->id}/edit")->assertOk();
        $this->actingAs($admin)->getJson('/admin/search?q=Госипотека')->assertOk()->assertJsonFragment(['title' => 'Госипотека Демо']);
    }

    public function test_favorite_and_blog_links(): void
    {
        $this->importDemo();
        $user = \App\Models\User::factory()->create(['role' => 'user']);
        $loan = Loan::where('slug', 'demo-ffin-otbasy')->first();
        $this->actingAs($user)->postJson('/favorites', ['type' => 'loan', 'id' => $loan->id])->assertOk()->assertJson(['on' => true]);
        $this->actingAs($user)->get('/account/favorites')->assertOk()->assertSee('Избранные кредиты')->assertSee('Госипотека Демо');

        $post = Post::create(['type' => 'post', 'title' => 'Как взять ипотеку', 'slug' => 'kak-vzyat-ipoteku', 'status' => 'published', 'published_at' => now()->subDay(), 'body' => '<p>Текст</p>']);
        $post->syncLinks(['loan:demo-ffin-otbasy'], $missing);
        $this->assertSame([], $missing);
        $this->assertSame(['FFIN'], $post->banks()->pluck('code')->all(), 'кредит тянет за собой банк');
        $this->get('/loans/demo-ffin-otbasy')->assertOk()->assertSee('Как взять ипотеку');
        $this->assertStringContainsString('Госипотека Демо', app(\App\Support\Blog\PostRenderer::class)->embed('loan', 'demo-ffin-otbasy'));
    }
}
