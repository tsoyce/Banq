<?php

namespace App\Services\Autofill;

use App\Services\Crawl\Fetcher;
use App\Services\News\FeedParser;

/**
 * A182 · Что можно узнать о сайте по его главной странице: название (og:site_name / title), описание, язык,
 * фирменный цвет (theme-color), значок (apple-touch-icon / icon с наибольшим размером), телефоны (tel:), ленты RSS/Atom.
 * Страницу открывает App\Services\Crawl\Fetcher (свой User-Agent, только http(s), не локальные адреса) — один запрос по кнопке человека.
 */
class SiteProfile
{
    public function __construct(private Fetcher $fetcher, private FeedParser $parser) {}

    /**
     * @return array{url: string, origin: string, name: ?string, title: ?string, description: ?string, lang: ?string,
     *               color: ?string, icon: ?string, phones: list<string>, feeds: list<array{url: string, title: ?string}>, body: string, type: ?string}
     */
    public function read(string $url): array
    {
        $url = self::normalize($url);
        $res = $this->fetcher->get($url, ['robots' => false, 'accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.5']);

        return self::parse($res->body, $res->url ?: $url, $res->contentType);
    }

    /** Разобрать HTML (вынесено для тестов). */
    public static function parse(string $html, string $url, ?string $type = null): array
    {
        $origin = self::origin($url);
        $profile = ['url' => $url, 'origin' => $origin, 'name' => null, 'title' => null, 'description' => null, 'lang' => null,
            'color' => null, 'icon' => null, 'phones' => [], 'feeds' => [], 'body' => $html, 'type' => $type];

        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument;
        $ok = trim($html) !== '' && $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (! $ok) {
            return $profile;
        }
        $x = new \DOMXPath($dom);
        $meta = function (string $key) use ($x): ?string {
            foreach ($x->query('//meta[@property or @name]') as $m) {
                if (strtolower($m->getAttribute('property') ?: $m->getAttribute('name')) === $key && ($c = trim($m->getAttribute('content'))) !== '') {
                    return html_entity_decode($c, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }

            return null;
        };

        $title = trim((string) ($x->query('//title')->item(0)?->textContent ?? ''));
        $profile['title'] = $title !== '' ? preg_replace('/\s+/u', ' ', $title) : null;
        $profile['name'] = $meta('og:site_name') ?? $meta('application-name') ?? self::brandFromTitle($profile['title']);
        $profile['description'] = $meta('description') ?? $meta('og:description');
        $profile['lang'] = ($l = strtolower(substr((string) $x->query('//html/@lang')->item(0)?->nodeValue, 0, 2))) !== '' ? $l : null;
        $color = $meta('theme-color');
        $profile['color'] = $color && preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $color) ? self::hex6($color) : null;

        // значок: apple-touch-icon → icon с наибольшим sizes → svg
        $best = null;
        foreach ($x->query('//link[@rel and @href]') as $l) {
            $rel = strtolower($l->getAttribute('rel'));
            $href = trim($l->getAttribute('href'));
            if ($href === '' || str_starts_with($href, 'data:')) {
                continue;
            }
            if (str_contains($rel, 'alternate') && preg_match('~(rss|atom|feed)\+xml|feed\+json~i', $l->getAttribute('type'))) {
                $profile['feeds'][] = ['url' => self::absolute($href, $url), 'title' => trim($l->getAttribute('title')) ?: null];

                continue;
            }
            if (! preg_match('/(^|\s)(icon|apple-touch-icon|apple-touch-icon-precomposed|mask-icon)(\s|$)/', $rel) || str_contains($rel, 'mask-icon')) {
                continue;
            }
            $size = (int) $l->getAttribute('sizes') ?: (str_contains($rel, 'apple') ? 180 : (str_ends_with(strtolower(parse_url($href, PHP_URL_PATH) ?? ''), '.svg') ? 512 : 16));
            if (! $best || $size > $best[0]) {
                $best = [$size, self::absolute($href, $url)];
            }
        }
        $profile['icon'] = $best[1] ?? null;

        foreach ($x->query('//a[starts-with(@href, "tel:")]') as $a) {
            $tel = trim(preg_replace('/[^\d+]/', '', substr($a->getAttribute('href'), 4)));
            if (strlen(ltrim($tel, '+')) >= 3 && ! in_array($tel, $profile['phones'], true)) {
                $profile['phones'][] = $tel;
            }
        }

        return $profile;
    }

    /** «Halyk Bank — Народный банк Казахстана | Главная» → «Halyk Bank». */
    public static function brandFromTitle(?string $title): ?string
    {
        if (! $title) {
            return null;
        }
        $part = trim(preg_split('/\s+[|—–:·-]\s+/u', $title)[0] ?? '');

        return $part !== '' ? $part : null;
    }

    public static function normalize(string $url): string
    {
        $url = trim($url);

        $url = preg_match('~^https?://~i', $url) ? $url : 'https://'.ltrim($url, '/');

        return parse_url($url, PHP_URL_PATH) ? $url : $url.'/';
    }

    public static function origin(string $url): string
    {
        $p = parse_url($url);

        return ($p['scheme'] ?? 'https').'://'.($p['host'] ?? '').(isset($p['port']) ? ':'.$p['port'] : '');
    }

    public static function absolute(string $href, string $base): string
    {
        if (preg_match('~^https?://~i', $href)) {
            return $href;
        }
        if (str_starts_with($href, '//')) {
            return (parse_url($base, PHP_URL_SCHEME) ?: 'https').':'.$href;
        }
        if (str_starts_with($href, '/')) {
            return self::origin($base).$href;
        }
        $dir = preg_replace('~[^/]*$~', '', (string) (parse_url($base, PHP_URL_PATH) ?: '/'));

        return self::origin($base).$dir.$href;
    }

    private static function hex6(string $c): string
    {
        $c = ltrim($c, '#');

        return '#'.strtoupper(strlen($c) === 3 ? $c[0].$c[0].$c[1].$c[1].$c[2].$c[2] : $c);
    }

    /** Похоже ли тело ответа на ленту RSS/Atom/JSON Feed. */
    public static function looksLikeFeed(string $body, ?string $type = null): bool
    {
        $head = ltrim(substr(preg_replace('/^\xEF\xBB\xBF/', '', $body), 0, 600));

        return (bool) preg_match('~(rss|atom|feed)\+xml|feed\+json~i', (string) $type)
            || preg_match('~<(rss|feed|rdf:RDF)\b~i', $head)
            || (str_starts_with($head, '{') && str_contains($head, 'jsonfeed.org'));
    }

    /** Название ленты из её XML (channel/title, feed/title). */
    public static function feedTitle(string $body): ?string
    {
        if (preg_match('~<(?:channel|feed)\b[^>]*>.*?<title[^>]*>(?:<!\[CDATA\[)?\s*(.*?)\s*(?:\]\]>)?</title>~is', $body, $m)) {
            $t = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            return $t !== '' ? $t : null;
        }
        if (str_starts_with(ltrim($body), '{') && ($j = json_decode($body, true)) && ! empty($j['title'])) {
            return (string) $j['title'];
        }

        return null;
    }

    public function fetcher(): Fetcher
    {
        return $this->fetcher;
    }

    public function parser(): FeedParser
    {
        return $this->parser;
    }
}
