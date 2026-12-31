<?php

namespace App\Http\Controllers;

use App\Models\AuthorRating;
use App\Models\Bank;
use App\Models\Card;
use App\Models\DepositProduct;
use App\Models\Loan;
use App\Models\PaymentSystem;
use App\Models\Perk;
use App\Models\Post;
use App\Models\PostSection;
use App\Models\ServicePackage;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * A251 · /sitemap.xml — карта сайта для поисковиков (нужна к переезду на tsoy.in: новые адреса узнаются без ожидания обхода).
 * Разделы витрины, публикации и страницы, банки, вклады, карты, кредиты, пакеты, платёжные системы. Кеш — 1 час, только массивы.
 * Адреса — от APP_URL, поэтому после смены домена карта сама станет на новый.
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = Cache::remember('sitemap.urls.'.md5((string) config('app.url')), 3600, fn () => $this->urls());

        return response()->view('seo.sitemap', ['urls' => $urls], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** @return list<array{loc: string, lastmod: ?string}> */
    private function urls(): array
    {
        $out = [];
        $add = function (string $loc, $at = null) use (&$out) {
            $out[$loc] = ['loc' => $loc, 'lastmod' => $at?->toAtomString()];
        };
        // A606 · раздел без записей ни в одной стране поисковикам не нужен
        $fill = app(\App\Support\SectionFill::class);
        $cc = app(\App\Support\CurrentCountry::class);
        $filled = fn (string $section) => $cc->all()->isEmpty() || $cc->all()->contains(fn ($c) => $fill->has($section, $c->id));
        // A361 · + плюшки, авторские и народный рейтинги, отзывы, сравнение, «Что нового»
        foreach (['home', 'blog.index', 'news.index', 'banks.index', 'deposits.index', 'cards.index', 'loans.index', 'packages.index', 'payment-systems.index', 'ratings', 'author',
            'perks.index', 'ratings.author', 'ratings.people', 'reviews.index', 'compare.index', 'changelog'] as $name) {
            if (app('router')->has($name) && $filled(strtok($name, '.'))) {
                $add(route($name));
            }
        }
        // A374 · разделы-каталоги в каждой стране (/kz/deposits, /uz/deposits), когда стран больше одной
        if ($cc->hasChoice()) {
            foreach ($cc->all() as $country) {
                foreach (\App\Support\CountryUrl::SCOPED as $path) {
                    if ($fill->has($path, $country->id)) {
                        $add(\App\Support\CountryUrl::for($country, $path));
                    }
                }
            }
        }
        $safe = function (callable $fn) {
            try {
                $fn();
            } catch (\Throwable) {
                // таблицы ещё нет (до миграций) — пропускаем раздел
            }
        };
        $safe(fn () => Post::withoutGlobalScopes()->whereIn('type', ['post', 'page'])->published()->orderByDesc('published_at')->limit(5000)->get()
            ->each(fn (Post $p) => $add($p->url(), $p->updated_at ?? $p->published_at)));
        $safe(fn () => Bank::query()->open()->get(['id', 'slug', 'updated_at'])->each(fn ($b) => $add(route('banks.show', $b->slug), $b->updated_at)));
        $safe(fn () => DepositProduct::query()->where('is_active', true)->whereHas('bank', fn ($q) => $q->open())->get(['id', 'slug', 'updated_at'])
            ->each(fn ($d) => $add(route('deposits.show', $d->slug), $d->updated_at)));
        foreach ([[Card::class, 'cards.show'], [Loan::class, 'loans.show'], [ServicePackage::class, 'packages.show'], [PaymentSystem::class, 'payment-systems.show']] as [$model, $route]) {
            $safe(fn () => $model::query()->active()->when($model !== PaymentSystem::class, fn ($q) => $q->whereHas('bank', fn ($b) => $b->open()))->get()->each(fn ($m) => $add(route($route, $m->slug), $m->updated_at)));
        }

        // A361 · разделы журнала, плюшки и авторские рейтинги — у них есть страницы, но в карте сайта их не было
        $safe(fn () => PostSection::query()->active()->get()->each(fn (PostSection $s) => $add($s->url(), $s->updated_at)));
        $safe(fn () => Perk::query()->active()->get()->each(fn (Perk $p) => $add($p->url(), $p->updated_at)));
        $safe(fn () => AuthorRating::query()->published()->get()->each(fn (AuthorRating $r) => $add($r->url(), $r->updated_at)));

        return array_values($out);
    }
}
