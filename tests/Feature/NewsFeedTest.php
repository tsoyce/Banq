<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Country;
use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Models\Post;
use App\Models\User;
use App\Services\Crawl\RobotsTxt;
use App\Services\News\FeedParser;
use App\Services\News\NewsCollector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A100–A102, A105 · Новости рынка: разбор лент, robots.txt, сбор без повторов, связи с банками, модерация, витрина. */
class NewsFeedTest extends TestCase
{
    use RefreshDatabase;

    private Country $kz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        $this->kz = Country::where('code', 'KZ')->firstOrFail();
        Bank::create(['code' => 'HSBK', 'name' => 'Народный Банк Казахстана', 'short_name' => 'Halyk Bank', 'aliases' => ['Halyk', 'Халык'], 'country_id' => $this->kz->id]);
        Bank::create(['code' => 'BCC', 'name' => 'Банк ЦентрКредит', 'short_name' => 'BCC', 'aliases' => ['ЦентрКредит'], 'country_id' => $this->kz->id]);
        Http::preventStrayRequests();
    }

    private function rss(array $items): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/"><channel><title>Лента</title>';
        foreach ($items as $i => [$title, $desc]) {
            $xml .= '<item><title>'.htmlspecialchars($title).'</title><link>https://news.example.kz/a/'.$i.'</link><guid>https://news.example.kz/a/'.$i.'</guid>'
                .'<pubDate>'.now()->subHours($i + 1)->toRfc2822String().'</pubDate><description><![CDATA[<p>'.$desc.'</p><img src="/i/'.$i.'.jpg">]]></description></item>';
        }

        return $xml.'</channel></rss>';
    }

    private function source(array $attrs = []): NewsSource
    {
        return NewsSource::create($attrs + ['name' => 'Тестовая лента', 'url' => 'https://news.example.kz/rss', 'country_id' => $this->kz->id, 'kind' => 'rss', 'category' => 'media']);
    }

    public function test_seeded_kz_sources_are_moderated_and_filtered(): void
    {
        $seeded = NewsSource::query()->where('country_id', $this->kz->id)->get();
        $this->assertGreaterThanOrEqual(4, $seeded->count());
        $this->assertFalse($seeded->contains('auto_publish', true), 'стартовые источники — только с модерацией');
        $this->assertNotNull($seeded->firstWhere('url', 'https://tengrinews.kz/news.rss')->include_words, 'общее СМИ — с фильтром слов');
    }

    public function test_parser_understands_rss_atom_json_feed_and_html(): void
    {
        $p = new FeedParser;
        $rss = $p->parse($this->rss([['Halyk снизил ставки', 'Текст &amp; ещё']]), 'https://news.example.kz/rss');
        $this->assertSame('Halyk снизил ставки', $rss[0]['title']);
        $this->assertSame('Текст & ещё', $rss[0]['summary']);
        $this->assertSame('https://news.example.kz/i/0.jpg', $rss[0]['image'], 'картинка из описания, адрес — абсолютный');

        $atom = $p->parse('<feed xmlns="http://www.w3.org/2005/Atom"><entry><id>tag:1</id><title>Атом</title><link rel="alternate" href="https://a.kz/1"/><updated>2026-11-28T10:00:00Z</updated><summary>Коротко</summary></entry></feed>', 'https://a.kz/feed');
        $this->assertSame(['tag:1', 'https://a.kz/1', 'Атом'], [$atom[0]['guid'], $atom[0]['url'], $atom[0]['title']]);

        $json = $p->parse(json_encode(['version' => 'https://jsonfeed.org/version/1.1', 'items' => [['id' => 'x', 'url' => 'https://j.kz/x', 'title' => 'JSON', 'date_published' => '2026-11-28T09:00:00Z']]]), 'https://j.kz/feed.json');
        $this->assertSame('JSON', $json[0]['title']);

        $html = '<div class="list"><article class="n"><a class="t" href="/news/1">Первая новость</a><time datetime="2026-11-28T08:00:00+05:00">28 ноября</time><p class="lead">Анонс</p></article>'
            .'<article class="n"><a class="t" href="/news/2">Вторая</a><span class="d">27 ноября 2026, 14:05</span></article></div>';
        $items = $p->parse($html, 'https://bank.example.kz/press/', 'html', ['item' => 'article.n', 'title' => 'a.t', 'link' => 'a.t@href', 'date' => 'time@datetime', 'summary' => '.lead']);
        $this->assertCount(2, $items);
        $this->assertSame('https://bank.example.kz/news/1', $items[0]['url']);
        $this->assertSame('Анонс', $items[0]['summary']);
        $this->assertSame('2026-11-27 14:05', $p->date('27 ноября 2026, 14:05')->format('Y-m-d H:i'), 'русская дата');
    }

    public function test_robots_txt_rules(): void
    {
        $r = RobotsTxt::parse("User-agent: *\nDisallow: /private\nAllow: /private/rss\n\nUser-agent: BanqBot\nDisallow: /news/*.html$", 'BanqBot/1.0 (+https://bank.tsoy.in/bot)');
        $this->assertFalse($r->allows('https://x.kz/news/a.html'), 'своя группа BanqBot');
        $this->assertTrue($r->allows('https://x.kz/private/a'), 'группа * к BanqBot не применяется, когда есть своя');
        $star = RobotsTxt::parse("User-agent: *\nDisallow: /private\nAllow: /private/rss", 'OtherBot');
        $this->assertFalse($star->allows('https://x.kz/private/a'));
        $this->assertTrue($star->allows('https://x.kz/private/rss'), 'Allow длиннее — важнее');
    }

    /** A109 · На сервере кеш — файл, объекты из него не восстанавливаются (serializable_classes=false): robots.txt из кеша не должен ронять сбор. */
    public function test_robots_from_file_cache_survive_second_run(): void
    {
        config(['cache.default' => 'file', 'cache.serializable_classes' => false]);
        \Illuminate\Support\Facades\Cache::forgetDriver('file');
        \Illuminate\Support\Facades\Cache::store('file')->flush();
        Http::fake(['news.example.kz/robots.txt' => Http::response("User-agent: *\nCrawl-delay: 2\nDisallow: /private"), 'news.example.kz/rss*' => Http::response($this->rss([['Halyk ставки', 'x']]))]);
        $s = $this->source();
        $news = app(NewsCollector::class);
        $this->assertNull($news->run($s, true)['error']);
        $second = $news->run($s->fresh(), true);
        $this->assertNull($second['error'], 'второй сбор берёт robots.txt из файлового кеша');
        $this->assertSame(1, $second['seen']);
        $this->assertFalse(app(\App\Services\Crawl\Fetcher::class)->robots('https://news.example.kz/rss')->allows('https://news.example.kz/private/a'));
        \Illuminate\Support\Facades\Cache::store('file')->flush();
    }

    public function test_collect_dedupes_filters_links_banks_and_respects_robots(): void
    {
        Http::fake([
            'news.example.kz/robots.txt' => Http::response("User-agent: *\nDisallow: /admin"),
            'news.example.kz/rss*' => Http::response($this->rss([
                ['Halyk Bank снизил ставки по депозитам', 'Банк объявил'],
                ['Погода в Астане', 'Снег и ветер'],
                ['ЦентрКредит выпустил карту Visa', 'Кэшбэк до 5%'],
            ]), 200, ['ETag' => '"v1"']),
        ]);
        $source = $this->source(['include_words' => 'банк, ставк, карт']);
        $r = app(NewsCollector::class)->run($source);
        $this->assertSame(['new' => 2, 'filtered' => 1], ['new' => $r['new'], 'filtered' => $r['filtered']]);
        $this->assertSame('"v1"', $source->fresh()->etag, 'ETag — для условного запроса в следующий раз');

        $halyk = NewsItem::where('title', 'like', 'Halyk%')->first();
        $this->assertSame('published', $halyk->status, 'A231 · по теме и бесспорно — сразу на сайт');
        $this->assertSame(['HSBK'], $halyk->banks->pluck('code')->all());
        $this->assertSame(['BCC'], NewsItem::where('title', 'like', 'ЦентрКредит%')->first()->banks->pluck('code')->all());

        // повторный сбор — без дублей; та же новость в другом источнике склеивается
        $this->assertSame(2, app(NewsCollector::class)->run($source, true)['seen']);
        $other = $this->source(['name' => 'Другая', 'url' => 'https://news.example.kz/rss?other=1']);
        $r2 = app(NewsCollector::class)->run($other, true);
        $this->assertSame([2, 1], [$r2['duplicates'], $r2['off_topic']], 'у второго источника нет фильтра слов — «Погоду» отсекает проверка темы');
        $this->assertSame(2, NewsItem::count());

        // robots.txt запрещает — не ходим и помечаем
        Http::fake(['closed.example.kz/robots.txt' => Http::response("User-agent: *\nDisallow: /"), 'closed.example.kz/*' => Http::response('nope', 500)]);
        $closed = $this->source(['name' => 'Закрытый', 'url' => 'https://closed.example.kz/rss']);
        $this->assertSame('blocked', app(NewsCollector::class)->run($closed)['status']);
        $this->assertSame(1, $closed->fresh()->fails);
        Http::assertNotSent(fn ($req) => $req->url() === 'https://closed.example.kz/rss');
    }

    public function test_local_addresses_are_refused(): void
    {
        $s = $this->source(['url' => 'http://127.0.0.1/feed']);
        $r = app(NewsCollector::class)->run($s);
        $this->assertSame('error', $r['status']);
        $this->assertStringContainsString('внутреннюю сеть', $r['error']);
    }

    public function test_published_news_shows_on_home_feed_and_bank_page(): void
    {
        $s = $this->source(['auto_publish' => true]);
        Http::fake(['news.example.kz/robots.txt' => Http::response('', 404), 'news.example.kz/rss' => Http::response($this->rss([['Halyk Bank поднял ставки', 'Подробности'], ['Halyk черновик', 'x']]))]);
        app(NewsCollector::class)->run($s);
        NewsItem::where('title', 'Halyk черновик')->update(['status' => 'rejected']);

        $this->get('/')->assertOk()->assertSee('Новости рынка')->assertSee('Halyk Bank поднял ставки')->assertDontSee('Halyk черновик');
        $this->get('/news')->assertOk()->assertSee('Halyk Bank поднял ставки')->assertSee('Тестовая лента')->assertDontSee('Halyk черновик');
        $this->get('/news?bank=halyk-bank')->assertOk()->assertSee('Halyk Bank поднял ставки');
        $this->get('/banks/halyk-bank')->assertOk()->assertSee('Новости банка')->assertSee('Halyk Bank поднял ставки');

        $item = NewsItem::where('title', 'Halyk Bank поднял ставки')->first();
        $this->get(route('news.go', $item))->assertRedirect($item->url);
        $this->assertSame(1, $item->fresh()->clicks);
        $this->get(route('news.go', NewsItem::where('status', 'rejected')->first()))->assertNotFound();
    }

    public function test_admin_moderates_bulk_and_turns_into_draft(): void
    {
        $s = $this->source();
        $a = NewsItem::create(['news_source_id' => $s->id, 'country_id' => $this->kz->id, 'guid_hash' => 'a', 'title_hash' => 'a', 'url' => 'https://n.kz/a', 'title' => 'Новость А', 'summary' => 'Анонс А', 'published_at' => now()]);
        $b = NewsItem::create(['news_source_id' => $s->id, 'country_id' => $this->kz->id, 'guid_hash' => 'b', 'title_hash' => 'b', 'url' => 'https://n.kz/b', 'title' => 'Новость Б', 'published_at' => now()]);
        app(NewsCollector::class)->attach($a, ['bank' => [Bank::where('code', 'HSBK')->value('id')]], true);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.resource.index', 'news'))->assertOk()->assertSee('Новость А')->assertSee('На проверке');
        $this->actingAs($admin)->post(route('admin.resource.bulk', 'news'), ['action' => 'publish', 'ids' => [$a->id, $b->id]])->assertRedirect();
        $this->assertSame(['published', 'published'], NewsItem::orderBy('id')->pluck('status')->all());
        $this->assertSame($admin->id, $a->fresh()->moderated_by);

        $this->actingAs($admin)->post(route('admin.news.moderate', $b), ['status' => 'rejected'])->assertRedirect();
        $this->assertSame('rejected', $b->fresh()->status);

        $this->actingAs($admin)->post(route('admin.news.draft', $a))->assertRedirect();
        $post = Post::withoutGlobalScopes()->find($a->fresh()->post_id);
        $this->assertSame(['draft', 'news', 'https://n.kz/a'], [$post->status, $post->kind, $post->source_url]);
        $this->assertTrue($post->banks()->where('code', 'HSBK')->exists(), 'связи переходят в публикацию');

        $this->actingAs($admin)->get(route('admin.resource.edit', ['news-sources', $s->id]))->assertOk()->assertSee('Собрать сейчас');
        $this->actingAs(User::factory()->create(['role' => 'user']))->get(route('admin.resource.index', 'news'))->assertForbidden();
    }

    public function test_admin_creates_source_and_previews_it(): void
    {
        Http::fake(['feed.example.kz/robots.txt' => Http::response('', 404), 'feed.example.kz/*' => Http::response($this->rss([['Kaspi ставки', 'x']]))]);
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.resource.store', 'news-sources'), [
            'name' => 'Новая лента', 'kind' => 'rss', 'url' => 'https://feed.example.kz/rss', 'category' => 'media', 'country_id' => $this->kz->id,
            'interval_minutes' => 30, 'max_age_days' => 7, 'is_active' => 1, 'publish_mode' => 'smart',
        ])->assertRedirect();
        $s = NewsSource::where('name', 'Новая лента')->firstOrFail();
        $this->assertSame('https://feed.example.kz', $s->site_url);
        $this->actingAs($admin)->post(route('admin.news.preview', $s))->assertRedirect()->assertSessionHas('news_preview');
        $this->assertSame(0, NewsItem::count(), 'проверка ничего не пишет');
    }

    /** A106 · «Собрать все сейчас»: итог по каждому источнику, ошибка сети видна; A107 · новые ленты РФ/КЗ. */
    public function test_admin_runs_all_sources_now_and_sees_errors(): void
    {
        $this->assertTrue(NewsSource::where('url', 'https://www.cbr.ru/rss/RssPress')->where('auto_publish', true)->exists(), 'ЦБ РФ — официальный, сразу на сайт');
        $this->assertTrue(NewsSource::where('url', 'https://inbusiness.kz/ru/rss')->exists());
        NewsSource::query()->update(['is_active' => false]);
        $this->source(['name' => 'Рабочая лента']);
        $this->source(['name' => 'Сломанная лента', 'url' => 'https://down.example.kz/rss']);
        Http::fake([
            'news.example.kz/robots.txt' => Http::response('', 404), 'news.example.kz/rss*' => Http::response($this->rss([['Halyk ставки', 'x'], ['BCC карты', 'y']])),
            'down.example.kz/*' => Http::response('', 503),
        ]);
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.resource.index', 'news-sources'))->assertOk()->assertSee('Собрать все сейчас');

        $this->actingAs($admin)->from(route('admin.resource.index', 'news-sources'))->post(route('admin.news.run-all'))
            ->assertRedirect(route('admin.resource.index', 'news-sources'))->assertSessionHas('news_runs');
        $this->assertSame(2, NewsItem::published()->count(), 'A231 · бесспорное по теме — сразу на сайт');
        $this->actingAs($admin)->withSession(['news_runs' => session('news_runs')])->get(route('admin.resource.index', 'news-sources'))
            ->assertSee('Сбор только что')->assertSee('Сломанная лента')->assertSee('ошибка');
        $this->assertSame('error', NewsSource::where('name', 'Сломанная лента')->value('last_status'));
    }

    /** A230–A232 · Тема «банки и финансы» и спорность: не по теме не сохраняем, бесспорное — на сайт, спорное — на проверку с причиной. */
    public function test_triage_keeps_topic_and_sends_disputed_for_review(): void
    {
        Http::fake([
            'news.example.kz/robots.txt' => Http::response('', 404),
            'news.example.kz/rss*' => Http::response($this->rss([
                ['Нацбанк сохранил базовую ставку на уровне 16,5%', 'Решение по базовой ставке'],
                ['Отпуск лекарств по льготным программам вырос на 6%', 'Минздрав'],
                ['Астанчане смогут добраться до избирательных участков бесплатно', 'Автобусы'],
                ['Суд арестовал активы бывшего владельца банка', 'Прокуратура'],
                ['Halyk Bank выпустил новую карту', 'С кэшбэком'],
                ['Футболисты сборной выиграли матч', 'Чемпионат'],
                ['Курс тенге укрепился к доллару', 'Торги на KASE'],
            ])),
        ]);
        $s = $this->source();
        $r = app(NewsCollector::class)->run($s);
        $this->assertSame(['new' => 4, 'published' => 3, 'review' => 1, 'off_topic' => 3], array_intersect_key($r, array_flip(['new', 'published', 'review', 'off_topic'])));
        $court = NewsItem::where('title', 'like', 'Суд%')->firstOrFail();
        $this->assertSame('pending', $court->status);
        $this->assertContains('legal', $court->flags);
        $this->assertContains('суд и следствие', $court->flagLabels());
        $this->assertSame('published', NewsItem::where('title', 'like', 'Курс тенге%')->value('status'));
        $this->assertFalse(NewsItem::where('title', 'like', 'Футбол%')->exists());

        // режим «всё на проверку» и доверенный
        $review = $this->source(['name' => 'Строгий', 'url' => 'https://news.example.kz/rss?strict=1', 'publish_mode' => 'review']);
        app(NewsCollector::class)->run($review);
        $this->assertSame(0, NewsItem::where('news_source_id', $review->id)->published()->count());

        // админка: причина в списке и фильтр «Спорность»
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.resource.index', ['news', 'flag' => 'any']))->assertOk()->assertSee('суд и следствие')->assertDontSee('Курс тенге');
        $this->actingAs($admin)->get(route('admin.resource.edit', ['news', $court->id]))->assertSee('Почему на проверке');
    }

    public function test_retriage_cleans_up_previously_collected(): void
    {
        $s = $this->source();
        $mk = fn ($t, $st = 'pending', $by = null) => NewsItem::create(['news_source_id' => $s->id, 'country_id' => $this->kz->id, 'guid_hash' => md5($t), 'title_hash' => md5($t),
            'url' => 'https://n.kz/'.md5($t), 'title' => $t, 'published_at' => now(), 'status' => $st, 'moderated_by' => $by]);
        $a = $mk('Банки снизили ставки по вкладам');
        $b = $mk('Погода на выходных: снегопад');
        $c = $mk('Мошенники выманили деньги у клиентов банка');
        $d = $mk('Погода, но решил модератор', 'published', $this->admin()->id);
        $this->artisan('banq:news-retriage')->assertSuccessful();
        $this->assertSame(['published', 'rejected', 'pending', 'published'], [$a->fresh()->status, $b->fresh()->status, $c->fresh()->status, $d->fresh()->status]);
        $this->assertContains('fraud', $c->fresh()->flags);
    }
}
