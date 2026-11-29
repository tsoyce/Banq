<?php

namespace App\Services\News;

use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Models\Post;
use App\Services\Crawl\CrawlBlocked;
use App\Services\Crawl\Fetcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * A100 · Сбор новостей: источник → загрузка (вежливо, robots.txt, условный запрос) → разбор → фильтр слов и возраста →
 * без повторов (в источнике — по guid, между источниками — по заголовку за 3 дня) → связи с банками/МПС → запись.
 * A231 · Тема и спорность — NewsTriage: не по теме не сохраняем, бесспорное сразу на сайт, спорное ждёт проверки (режим источника publish_mode).
 *
 *   run($source)   — один источник, отчёт ['new', 'seen', 'filtered', 'old', 'duplicates', 'status', 'error']
 *   preview($src)  — то же без записи (проверка настроек в админке)
 *   runDue()       — все «созревшие» источники (cron: banq:news-fetch каждые 10 минут)
 *   ensureFresh()  — без cron: после ответа посетителю, не чаще config('banq.news.refresh_minutes')
 */
class NewsCollector
{
    public function __construct(private Fetcher $fetcher, private FeedParser $parser, private EntityLinker $linker, private NewsTriage $triage) {}

    public function run(NewsSource $source, bool $force = false): array
    {
        $report = ['new' => 0, 'published' => 0, 'review' => 0, 'seen' => 0, 'filtered' => 0, 'off_topic' => 0, 'old' => 0, 'duplicates' => 0, 'status' => 'ok', 'error' => null];
        try {
            $res = $this->fetcher->get($source->url, [
                'etag' => $force ? null : $source->etag, 'last_modified' => $force ? null : $source->last_modified,
                'robots' => $source->respect_robots, 'accept' => $source->kind === 'html' ? 'text/html' : null,
            ] + ($source->kind === 'html' ? [] : []));
            if ($res->notModified()) {
                $report['status'] = 'not_modified';
            } else {
                $items = $this->parser->parse($res->body, $source->url, $source->kind, (array) $source->config);
                $report = $this->store($source, $items, $report);
                $source->etag = $res->etag;
                $source->last_modified = $res->lastModified;
            }
            $source->fails = 0;
            $source->last_error = null;
        } catch (CrawlBlocked $e) {
            [$report['status'], $report['error']] = ['blocked', $e->getMessage()];
            $source->fails = min(10, $source->fails + 1);
            $source->last_error = Str::limit($e->getMessage(), 490);
        } catch (Throwable $e) {
            [$report['status'], $report['error']] = ['error', $e->getMessage()];
            $source->fails = min(10, $source->fails + 1);
            $source->last_error = Str::limit($e->getMessage(), 490);
        }
        $source->last_status = $report['status'];
        $source->last_new = $report['new'];
        $source->last_fetched_at = now();
        $source->save();

        return $report;
    }

    /** Проверка источника без записи: что бы попало и куда. */
    public function preview(NewsSource $source): array
    {
        $res = $this->fetcher->get($source->url, ['robots' => $source->respect_robots]);
        $items = $this->parser->parse($res->body, $source->url, $source->kind, (array) $source->config);

        return array_map(function ($it) use ($source) {
            $a = $this->triage->assess($source, $it);

            return $it + ['passes' => $this->passes($source, $it) && $a['verdict'] !== 'drop', 'verdict' => $a['verdict'], 'topic' => $a['topic'], 'flags' => $a['flags'],
                'banks' => count($a['links']['bank']) + count($a['links']['payment_system'])];
        }, array_slice($items, 0, 20));
    }

    /** @param list<array> $items */
    public function store(NewsSource $source, array $items, array $report): array
    {
        $maxAge = now()->subDays(max(1, $source->max_age_days));
        foreach ($items as $it) {
            $guid = hash('sha256', $it['guid']);
            if (NewsItem::query()->where('news_source_id', $source->id)->where('guid_hash', $guid)->exists()) {
                $report['seen']++;

                continue;
            }
            if ($it['published_at'] && $it['published_at']->lt($maxAge)) {
                $report['old']++;

                continue;
            }
            if (! $this->passes($source, $it)) {
                $report['filtered']++;

                continue;
            }
            $a = $this->triage->assess($source, $it); // A231
            if ($a['verdict'] === 'drop') {
                $report['off_topic']++;

                continue;
            }
            $titleHash = self::titleHash($it['title']);
            $dup = NewsItem::query()->where('title_hash', $titleHash)->where('news_source_id', '!=', $source->id)
                ->where('created_at', '>=', now()->subDays(3))->exists();
            if ($dup) {
                $report['duplicates']++;

                continue;
            }

            DB::transaction(function () use ($source, $it, $guid, $titleHash, $a) {
                $item = NewsItem::create([
                    'news_source_id' => $source->id, 'country_id' => $source->country_id,
                    'guid_hash' => $guid, 'title_hash' => $titleHash, 'url' => Str::limit($it['url'], 990, ''),
                    'title' => $it['title'], 'summary' => $it['summary'], 'image_url' => $it['image'], 'author' => $it['author'],
                    'published_at' => $it['published_at'] ?? now(),
                    'status' => $a['verdict'] === 'publish' ? 'published' : 'pending',
                    'topic_score' => max(-999, min(999, $a['topic'])), 'flags' => $a['flags'] ?: null, 'theme' => $a['theme'],
                ]);
                $this->attach($item, $a['links'], true);
            });
            $report['new']++;
            $report[$a['verdict'] === 'publish' ? 'published' : 'review']++;
        }

        return $report;
    }

    /** Связи: ['bank' => [id…], 'payment_system' => [id…]]. */
    public function attach(NewsItem $item, array $links, bool $auto): void
    {
        $rows = [];
        foreach ($links as $type => $ids) {
            foreach (array_unique($ids) as $id) {
                $rows[] = ['news_item_id' => $item->id, 'linkable_type' => $type, 'linkable_id' => (int) $id, 'is_auto' => $auto];
            }
        }
        if ($rows) {
            DB::table('news_item_links')->insertOrIgnore($rows);
        }
    }

    /** Фильтр слов: есть «включить» — нужно хотя бы одно; «исключить» — ни одного. */
    public function passes(NewsSource $source, array $it): bool
    {
        $text = mb_strtolower($it['title'].' '.($it['summary'] ?? ''));
        $inc = NewsSource::words($source->include_words);
        $exc = NewsSource::words($source->exclude_words);
        if ($inc && ! collect($inc)->contains(fn ($w) => str_contains($text, $w))) {
            return false;
        }

        return ! collect($exc)->contains(fn ($w) => str_contains($text, $w));
    }

    public static function titleHash(string $title): string
    {
        return hash('sha256', preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($title)));
    }

    /** @return array<int, array> отчёты по id источника */
    public function runDue(?int $limit = null, bool $force = false): array
    {
        $out = [];
        $sources = NewsSource::query()->active()->orderByRaw('last_fetched_at is not null')->orderBy('last_fetched_at')->get()
            ->filter(fn (NewsSource $s) => $force || $s->isDue());
        foreach ($limit ? $sources->take($limit) : $sources as $s) {
            $out[$s->id] = $this->run($s, $force);
        }

        return $out;
    }

    /** Без cron: «созревшие» источники — после ответа посетителю. */
    public function ensureFresh(): void
    {
        if (! config('banq.news.auto_refresh') || app()->runningUnitTests()) {
            return;
        }
        if (! \App\Support\SchedulerPulse::webRefreshAllowed()) { // A150 · cron жив — собирает он, обработчик PHP не держим
            return;
        }
        if (! Cache::add('banq.news.attempt', true, now()->addMinutes((int) config('banq.news.refresh_minutes', 15)))) {
            return;
        }
        defer(function () {
            try {
                $this->runDue((int) config('banq.news.per_run', 4));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /** Чистка: отклонённые и непроверенные старше keep_days. */
    public function prune(): int
    {
        return NewsItem::query()->whereIn('status', ['rejected', 'pending'])->whereNull('post_id')
            ->where('created_at', '<', now()->subDays((int) config('banq.news.keep_days', 120)))->delete();
    }

    /** Переписать в журнал: черновик-новость с анонсом, ссылкой на первоисточник и теми же связями. */
    public function toDraft(NewsItem $item, int $userId): Post
    {
        if ($item->post_id && ($p = Post::query()->withoutGlobalScopes()->find($item->post_id))) {
            return $p;
        }
        $source = e($item->sourceName());
        $body = ($item->summary ? '<p>'.e($item->summary).'</p>' : '')
            .'<p><em>Черновик по новости источника — перепишите своими словами.</em> Источник: <a href="'.e($item->url).'" rel="nofollow noopener" target="_blank">'.$source.'</a>.</p>';
        $base = Str::limit(Str::slug($item->title, '-', 'ru'), 120, '') ?: 'news';
        for ($i = 1, $slug = $base; Post::withoutGlobalScopes()->where('slug', $slug)->exists(); $slug = $base.'-'.++$i);
        $post = Post::create([
            'type' => 'post', 'kind' => 'news', 'status' => 'draft', 'title' => Str::limit($item->title, 200, ''), 'slug' => $slug,
            'lead' => $item->summary ? Str::limit($item->summary, 395) : null, 'body' => $body, 'author_id' => $userId, 'country_id' => $item->country_id,
            'source_name' => Str::limit($item->sourceName(), 120, ''), 'source_url' => Str::limit($item->url, 250, ''),
            'meta' => ['news_item_id' => $item->id],
        ]);
        foreach (DB::table('news_item_links')->where('news_item_id', $item->id)->get() as $l) {
            DB::table('postables')->insertOrIgnore(['post_id' => $post->id, 'postable_type' => $l->linkable_type, 'postable_id' => $l->linkable_id, 'is_primary' => true]);
        }
        $item->update(['post_id' => $post->id]);

        return $post;
    }
}
