<?php

namespace App\Services\Crawl;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A100 · Вежливый загрузчик для сборщиков новостей и данных: свой User-Agent со ссылкой на страницу о боте,
 * robots.txt (кеш на сутки), Crawl-delay и пауза между запросами к одному сайту, условные запросы (ETag / Last-Modified),
 * ограничение размера ответа, только http(s) и не на локальные адреса.
 * Настройки — config('banq.crawl').
 */
class Fetcher
{
    public function userAgent(): string
    {
        return (string) config('banq.crawl.user_agent');
    }

    /**
     * @param  array{etag?: ?string, last_modified?: ?string, accept?: string, robots?: bool}  $opt
     *
     * @throws CrawlBlocked robots.txt запрещает адрес
     * @throws RuntimeException сеть, код ответа ≥ 400, слишком большой ответ
     */
    public function get(string $url, array $opt = []): FetchResult
    {
        $this->guardUrl($url);
        if (($opt['robots'] ?? true) && ! $this->robots($url)->allows($url)) {
            throw new CrawlBlocked('robots.txt сайта запрещает обход этого адреса');
        }
        $this->throttle($url);

        $headers = array_filter([
            'If-None-Match' => $opt['etag'] ?? null,
            'If-Modified-Since' => $opt['last_modified'] ?? null,
            'Accept' => $opt['accept'] ?? 'application/rss+xml, application/atom+xml, application/feed+json, application/xml;q=0.9, text/html;q=0.8, */*;q=0.5',
            'Accept-Language' => 'ru,kk;q=0.9,en;q=0.7',
        ]);
        $res = Http::timeout((int) config('banq.crawl.timeout', 15))->connectTimeout(8)
            ->withUserAgent($this->userAgent())->withHeaders($headers)
            ->withOptions(['allow_redirects' => ['max' => 4, 'protocols' => ['http', 'https']]])
            ->get($url);

        if ($res->status() === 304) {
            return new FetchResult(304, '', $url, null, $opt['etag'] ?? null, $opt['last_modified'] ?? null);
        }
        if ($res->failed()) {
            throw new RuntimeException('сайт ответил '.$res->status());
        }
        $body = $res->body();
        if (strlen($body) > (int) config('banq.crawl.max_bytes', 5_000_000)) {
            throw new RuntimeException('ответ больше '.round(config('banq.crawl.max_bytes') / 1e6, 1).' МБ');
        }

        return new FetchResult($res->status(), $body, $url, $res->header('Content-Type') ?: null, $res->header('ETag') ?: null, $res->header('Last-Modified') ?: null);
    }

    /** robots.txt сайта (кеш на сутки). Сеть недоступна — считаем, что можно (сам запрос всё равно упадёт). */
    public function robots(string $url): RobotsTxt
    {
        $origin = $this->origin($url);

        // A109 · В кеше — массив (кеш на сервере не восстанавливает объекты: serializable_classes=false); ключ v2 — мимо старых записей.
        return RobotsTxt::fromArray(Cache::remember('crawl.robots.v2.'.sha1($origin), now()->addDay(), function () use ($origin) {
            try {
                $r = Http::timeout(8)->withUserAgent($this->userAgent())->get($origin.'/robots.txt');
            } catch (\Throwable) {
                return (new RobotsTxt)->toArray();
            }
            if (in_array($r->status(), [401, 403], true)) {
                return (new RobotsTxt([], null, true))->toArray();
            }

            return ($r->successful() ? RobotsTxt::parse($r->body(), $this->userAgent()) : new RobotsTxt)->toArray();
        }));
    }

    /** Пауза между запросами к одному сайту: Crawl-delay из robots.txt или config('banq.crawl.delay'). */
    private function throttle(string $url): void
    {
        $key = 'crawl.last.'.sha1($this->origin($url));
        $delay = max((float) config('banq.crawl.delay', 1), (float) ($this->robots($url)->delay ?? 0));
        $delay = min($delay, 10.0);
        $last = (float) Cache::get($key, 0);
        $wait = $last + $delay - microtime(true);
        if ($wait > 0 && ! app()->runningUnitTests()) {
            usleep((int) ($wait * 1e6));
        }
        Cache::put($key, microtime(true), 60);
    }

    private function origin(string $url): string
    {
        $p = parse_url($url);

        return ($p['scheme'] ?? 'https').'://'.($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '');
    }

    /** Только http(s) и не внутренние адреса (сборщик не должен ходить в локальную сеть сервера). */
    public function guardUrl(string $url): void
    {
        $p = parse_url($url);
        if (! in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) {
            throw new RuntimeException('нужен адрес http(s)://');
        }
        $host = strtolower(trim($p['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new RuntimeException('локальные адреса запрещены');
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (app()->runningUnitTests() ? [] : (gethostbynamel($host) ?: []));
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('адрес ведёт во внутреннюю сеть');
            }
        }
    }
}
