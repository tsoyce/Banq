<?php

namespace App\Services\News;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;
use Symfony\Component\CssSelector\CssSelectorConverter;
use Throwable;

/**
 * A100 · Разбор ленты в общий вид: RSS 2.0, RSS 1.0 (RDF), Atom, JSON Feed — сам по содержимому;
 * HTML-страница новостей — по селекторам из настроек источника:
 *   item — карточка новости (CSS), title / link / date / summary / image — внутри неё (CSS, «селектор@атрибут»).
 *
 * @phpstan-type Item array{guid: string, url: string, title: string, summary: ?string, image: ?string, author: ?string, published_at: ?Carbon}
 */
class FeedParser
{
    private const MONTHS = ['январ' => 1, 'феврал' => 2, 'март' => 3, 'апрел' => 4, 'ма' => 5, 'июн' => 6, 'июл' => 7, 'август' => 8, 'сентябр' => 9, 'октябр' => 10, 'ноябр' => 11, 'декабр' => 12];

    /** @return list<Item> */
    public function parse(string $body, string $baseUrl, string $kind = 'rss', array $config = []): array
    {
        $body = preg_replace('/^\xEF\xBB\xBF/', '', ltrim($body));
        if ($kind === 'html') {
            return $this->html($body, $baseUrl, $config);
        }
        if (str_starts_with($body, '{')) {
            return $this->jsonFeed($body, $baseUrl);
        }

        return $this->xml($body, $baseUrl);
    }

    // ── XML: RSS 2.0 / RDF / Atom ───────────────────────────

    private function xml(string $body, string $base): array
    {
        $prev = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
        if (! $xml) {
            throw new RuntimeException('это не лента RSS/Atom (XML не разобран)');
        }
        $root = strtolower($xml->getName());
        $ns = $xml->getDocNamespaces(true);

        return match (true) {
            $root === 'feed' => $this->atom($xml, $base),
            $root === 'rss' => $this->rssItems($xml->channel->item ?? [], $base),
            $root === 'rdf' => $this->rssItems($xml->children($ns[''] ?? 'http://purl.org/rss/1.0/')->item ?? [], $base, true),
            default => throw new RuntimeException('неизвестный формат ленты: <'.$xml->getName().'>'),
        };
    }

    private function rssItems(iterable $items, string $base, bool $rdf = false): array
    {
        $out = [];
        foreach ($items as $it) {
            $dc = $it->children('http://purl.org/dc/elements/1.1/');
            $media = $it->children('http://search.yahoo.com/mrss/');
            $link = trim((string) $it->link) ?: trim((string) ($it->guid ?? ''));
            $image = null;
            if (isset($it->enclosure) && str_starts_with((string) $it->enclosure['type'], 'image')) {
                $image = (string) $it->enclosure['url'];
            } elseif (isset($media->content) && (string) $media->content->attributes()['url']) {
                $image = (string) $media->content->attributes()['url'];
            } elseif (isset($media->thumbnail)) {
                $image = (string) $media->thumbnail->attributes()['url'];
            }
            $desc = (string) $it->description;
            $image ??= $this->firstImage($desc);
            $out[] = $this->item(
                guid: trim((string) ($it->guid ?? '')) ?: ($rdf ? (string) $it->attributes('http://www.w3.org/1999/02/22-rdf-syntax-ns#')['about'] : '') ?: $link,
                url: $link, title: (string) $it->title, summary: $desc, image: $image,
                author: (string) ($dc->creator ?? '') ?: (string) ($it->author ?? ''),
                date: (string) ($it->pubDate ?? '') ?: (string) ($dc->date ?? ''), base: $base,
            );
        }

        return array_values(array_filter($out));
    }

    private function atom(SimpleXMLElement $xml, string $base): array
    {
        $out = [];
        foreach ($xml->entry as $e) {
            $link = '';
            foreach ($e->link as $l) {
                $rel = (string) ($l['rel'] ?? 'alternate');
                if ($rel === 'alternate' || $link === '') {
                    $link = (string) $l['href'];
                }
            }
            $image = null;
            foreach ($e->link as $l) {
                if ((string) $l['rel'] === 'enclosure' && str_starts_with((string) $l['type'], 'image')) {
                    $image = (string) $l['href'];
                }
            }
            $summary = (string) ($e->summary ?? '') ?: (string) ($e->content ?? '');
            $out[] = $this->item(
                guid: (string) $e->id ?: $link, url: $link, title: (string) $e->title, summary: $summary,
                image: $image ?? $this->firstImage((string) ($e->content ?? '')),
                author: (string) ($e->author->name ?? ''), date: (string) ($e->published ?? '') ?: (string) ($e->updated ?? ''), base: $base,
            );
        }

        return array_values(array_filter($out));
    }

    // ── JSON Feed 1.x ───────────────────────────────────────

    private function jsonFeed(string $body, string $base): array
    {
        $j = json_decode($body, true);
        if (! is_array($j) || ! isset($j['items']) || ! is_array($j['items'])) {
            throw new RuntimeException('это не JSON Feed (нет items)');
        }

        return array_values(array_filter(array_map(fn ($it) => is_array($it) ? $this->item(
            guid: (string) ($it['id'] ?? $it['url'] ?? ''), url: (string) ($it['url'] ?? $it['external_url'] ?? ''), title: (string) ($it['title'] ?? ''),
            summary: (string) ($it['summary'] ?? $it['content_text'] ?? $it['content_html'] ?? ''), image: $it['image'] ?? $it['banner_image'] ?? null,
            author: (string) ($it['authors'][0]['name'] ?? $it['author']['name'] ?? ''), date: (string) ($it['date_published'] ?? $it['date_modified'] ?? ''), base: $base,
        ) : null, $j['items'])));
    }

    // ── HTML по селекторам ──────────────────────────────────

    private function html(string $body, string $base, array $config): array
    {
        $itemSel = trim((string) ($config['item'] ?? ''));
        if ($itemSel === '') {
            throw new RuntimeException('для HTML-страницы нужен селектор карточки новости (item)');
        }
        $doc = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new DOMXPath($doc);
        $css = new CssSelectorConverter;

        $out = [];
        try {
            $nodes = $xp->query($css->toXPath($itemSel));
        } catch (Throwable $e) {
            throw new RuntimeException('селектор item не разобран: '.$e->getMessage());
        }
        foreach ($nodes as $node) {
            $get = fn (string $key, string $default = '') => $this->pick($xp, $css, $node, (string) ($config[$key] ?? $default));
            $link = $get('link', 'a@href');
            $title = $get('title', ($config['link'] ?? '') ? '' : 'a');
            $out[] = $this->item(guid: $link, url: $link, title: $title ?: $get('link', 'a'), summary: $get('summary'), image: $get('image') ?: null,
                author: null, date: $get('date'), base: $base);
            if (count($out) >= 60) {
                break;
            }
        }

        return array_values(array_filter($out));
    }

    /** «.title a@href» → атрибут; «time@datetime»; без @ — текст; пустой селектор — пусто, «.» — сам узел. */
    private function pick(DOMXPath $xp, CssSelectorConverter $css, DOMElement $node, string $sel): string
    {
        if (trim($sel) === '') {
            return '';
        }
        $attr = null;
        if (preg_match('/^(.*?)@([a-z0-9_:-]+)$/i', trim($sel), $m)) {
            [$sel, $attr] = [trim($m[1]), $m[2]];
        }
        try {
            $target = $sel === '' || $sel === '.' ? $node : $xp->query($css->toXPath($sel, 'descendant-or-self::'), $node)->item(0);
        } catch (Throwable) {
            return '';
        }
        if (! $target instanceof DOMElement) {
            return '';
        }

        return trim($attr ? $target->getAttribute($attr) : $target->textContent);
    }

    // ── Общее ───────────────────────────────────────────────

    private function item(string $guid, string $url, string $title, ?string $summary, ?string $image, ?string $author, string $date, string $base): ?array
    {
        $title = $this->text($title, 300);
        $url = $this->absolute(trim($url), $base);
        if ($title === '' || ! $url || ! preg_match('#^https?://#i', $url)) {
            return null;
        }
        $image = $image ? $this->absolute(trim($image), $base) : null;

        return [
            'guid' => trim($guid) !== '' ? trim($guid) : $url,
            'url' => $url,
            'title' => $title,
            'summary' => $this->text((string) $summary, (int) config('banq.news.summary_chars', 360)) ?: null,
            'image' => $image && preg_match('#^https?://#i', $image) ? Str::limit($image, 990, '') : null,
            'author' => $this->text((string) $author, 160) ?: null,
            'published_at' => $this->date($date),
        ];
    }

    /** Текст без HTML и лишних пробелов, обрезка по слову. */
    public function text(string $html, int $limit): string
    {
        $t = html_entity_decode(strip_tags(preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = trim(preg_replace('/\s+/u', ' ', $t));

        return mb_strlen($t) > $limit ? rtrim(Str::limit($t, $limit - 1, ''), " ,.;:-").'…' : $t;
    }

    private function firstImage(string $html): ?string
    {
        return preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $html, $m) ? html_entity_decode($m[1]) : null;
    }

    public function absolute(string $url, string $base): string
    {
        if ($url === '' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            return $url;
        }
        $b = parse_url($base);
        $origin = ($b['scheme'] ?? 'https').'://'.($b['host'] ?? '');
        if (str_starts_with($url, '//')) {
            return ($b['scheme'] ?? 'https').':'.$url;
        }
        if (str_starts_with($url, '/')) {
            return $origin.$url;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');

        return $origin.$dir.$url;
    }

    /** Дата из ленты: RFC 822/ISO 8601, «28 ноября 2026, 14:05», «28.11.2026», «сегодня, 12:30». Будущее (кривые ленты) → сейчас. */
    public function date(string $raw): ?Carbon
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $tz = config('app.timezone');
        $s = mb_strtolower($raw);
        $time = preg_match('/(\d{1,2}):(\d{2})/', $s, $tm) ? [(int) $tm[1], (int) $tm[2]] : [0, 0];
        try {
            if (str_contains($s, 'сегодня') || str_contains($s, 'вчера')) {
                $d = Carbon::today($tz)->setTime(...$time);
                $d = str_contains($s, 'вчера') ? $d->subDay() : $d;
            } elseif (preg_match('/(\d{1,2})\s+([а-яё]+)\.?\s*(\d{4})?/u', $s, $m) && ($month = $this->month($m[2]))) {
                $d = Carbon::create((int) ($m[3] ?? 0 ?: now()->year), $month, (int) $m[1], ...$time, ...[0, $tz]);
            } elseif (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2,4})/', $s, $m)) {
                $y = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];
                $d = Carbon::create($y, (int) $m[2], (int) $m[1], ...$time, ...[0, $tz]);
            } else {
                $d = Carbon::parse($raw);
            }
        } catch (Throwable) {
            return null;
        }
        if (! $d || $d->year < 2000) {
            return null;
        }

        return $d->isFuture() && $d->diffInHours(now()) > 1 ? now() : $d;
    }

    private function month(string $word): ?int
    {
        foreach (self::MONTHS as $stem => $n) {
            if (str_starts_with($word, $stem) && ($stem !== 'ма' || in_array($word, ['мая', 'май', 'мае'], true))) {
                return $n;
            }
        }

        return null;
    }
}
