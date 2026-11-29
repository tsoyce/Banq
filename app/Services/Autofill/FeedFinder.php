<?php

namespace App\Services\Autofill;

use App\Models\Bank;
use App\Models\Country;
use Throwable;

/**
 * A184 · Источник новостей по адресу: сам адрес ленты или страница сайта → ищем <link rel="alternate"> с RSS/Atom,
 * затем типичные адреса (/rss, /feed, /rss.xml). Проверяем, что лента разбирается, берём её название и язык сайта.
 * Чей сайт — тоже узнаём: совпал с сайтом банка → «Банк» + банк и страна; с сайтом регулятора или ЦБ страны → «Регулятор» + страна.
 */
class FeedFinder
{
    private const GUESSES = ['/rss', '/feed', '/rss.xml'];

    public function __construct(private SiteProfile $site) {}

    /** @return array{values: array, message: string} */
    public function find(string $url): array
    {
        $url = SiteProfile::normalize($url);
        $res = $this->site->fetcher()->get($url, ['robots' => false]);
        $values = ['site_url' => SiteProfile::origin($res->url ?: $url)];

        if (SiteProfile::looksLikeFeed($res->body, $res->contentType)) {
            $feed = ['url' => $res->url ?: $url, 'body' => $res->body];
        } else {
            $page = SiteProfile::parse($res->body, $res->url ?: $url, $res->contentType);
            $values['language'] = $page['lang'];
            $values['name'] = $page['name'];
            $candidates = array_column($page['feeds'], 'url') ?: array_map(fn ($p) => $page['origin'].$p, self::GUESSES);
            $feed = null;
            foreach (array_slice(array_unique($candidates), 0, 3) as $c) {
                try {
                    $r = $this->site->fetcher()->get($c, ['robots' => false]);
                    if (SiteProfile::looksLikeFeed($r->body, $r->contentType)) {
                        $feed = ['url' => $r->url ?: $c, 'body' => $r->body];
                        break;
                    }
                } catch (Throwable) {
                    // следующий кандидат
                }
            }
        }

        $values += $this->owner($values['site_url']);
        if (! $feed) {
            return ['values' => $values + ['kind' => 'html', 'url' => $url],
                'message' => 'Ленты RSS на сайте не нашлось. Поставил вид «Страница» — задайте селекторы карточки новости ниже.'];
        }

        try {
            $count = count($this->site->parser()->parse($feed['body'], $feed['url']));
        } catch (Throwable) {
            $count = 0;
        }
        $title = SiteProfile::feedTitle($feed['body']);
        $values = array_merge($values, array_filter(['kind' => 'rss', 'url' => $feed['url'], 'name' => $title ?? ($values['name'] ?? null)]));

        return ['values' => $values, 'message' => 'Нашёл ленту'.($title ? ' «'.$title.'»' : '').': '.$count.' '.plural($count, 'запись', 'записи', 'записей').'.'];
    }

    /** Чей это сайт: банк из базы или регулятор/ЦБ страны. */
    private function owner(string $origin): array
    {
        $host = self::host($origin);
        if ($host === '') {
            return [];
        }
        $bank = Bank::query()->whereNotNull('website')->get(['id', 'country_id', 'website'])->first(fn ($b) => self::host((string) $b->website) === $host);
        if ($bank) {
            return ['category' => 'bank', 'bank_id' => $bank->id, 'country_id' => $bank->country_id];
        }
        foreach (Country::query()->get(['id', 'regulator', 'central_bank']) as $c) {
            foreach ([$c->regulator['url'] ?? null, $c->central_bank['url'] ?? null] as $u) {
                if ($u && self::host($u) === $host) {
                    return ['category' => 'regulator', 'country_id' => $c->id];
                }
            }
        }

        return [];
    }

    public static function host(string $url): string
    {
        return preg_replace('/^www\./', '', strtolower((string) parse_url(SiteProfile::normalize($url), PHP_URL_HOST)));
    }
}
