<?php

namespace App\Services\Autofill;

use App\Admin\Resource;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * A183 · Данные банка из открытых источников — по кнопке в форме банка, заполняются только пустые поля:
 * - по сайту: название, описание, фирменный цвет (theme-color), телефон, логотип (значок сайта сохраняется в public/uploads/banks);
 * - по названию — Wikidata (любая страна): официальное название, сайт, год основания, SWIFT, логотип с Wikimedia Commons;
 * - A243 · по рег. номеру (БИН, ОГРН…) или LEI — GLEIF, мировой реестр юрлиц финрынка (любая страна): юр. название, SWIFT, адрес.
 *   Открытый поиск по БИН на stat.gov.kz закрыт (нужен вход в кабинет), поэтому прежний источник убран.
 * Всё без ключей и платных API; источник недоступен — понятная ошибка, форма не трогается.
 */
class BankLookup
{
    public const WIKIDATA = 'https://www.wikidata.org/w/api.php';

    public const GLEIF = 'https://api.gleif.org/api/v1/lei-records';

    /** Чем бывает банк в Wikidata (P31): банк, финансовая организация, центральный банк. Подклассы ловим по SWIFT и совпадению сайта. */
    private const BANK_TYPES = ['Q22687', 'Q837171', 'Q66344'];

    public function __construct(private SiteProfile $site) {}

    /** @return array{values: array, message: string} */
    public function bySite(string $url): array
    {
        $p = $this->site->read($url);
        $values = array_filter([
            'website' => $p['origin'], 'name' => $p['name'], 'short_name' => $p['name'] && mb_strlen($p['name']) <= 40 ? $p['name'] : null,
            'description' => $p['description'] ? Str::limit($p['description'], 1000) : null,
            'brand_color' => $p['color'], 'phone' => $p['phones'][0] ?? null,
        ]);
        if ($p['icon'] && ($logo = $this->saveLogo($p['icon'], $p['name'] ?? FeedFinder::host($p['origin'])))) {
            $values['logo'] = $logo;
        }

        return ['values' => $values, 'upgrade' => ['logo'], 'message' => $values ? 'С сайта: '.self::list($values).'.' : 'На главной странице сайта нет ни названия, ни значка.'];
    }

    /** @return array{values: array, message: string} */
    public function byWikidata(string $query, ?string $website = null): array
    {
        $query = trim($query);
        if ($query === '') {
            throw new RuntimeException('Введите название банка');
        }
        $http = Http::timeout(12)->withUserAgent((string) config('banq.crawl.user_agent'));
        $ids = collect($http->get(self::WIKIDATA, ['action' => 'wbsearchentities', 'search' => $query, 'language' => 'ru', 'uselang' => 'ru', 'type' => 'item', 'limit' => 7, 'format' => 'json'])
            ->throw()->json('search', []))->pluck('id')->filter()->all();
        if (! $ids) {
            return ['values' => [], 'message' => 'В Wikidata не нашлось «'.$query.'».'];
        }
        $entities = $http->get(self::WIKIDATA, ['action' => 'wbgetentities', 'ids' => implode('|', $ids), 'props' => 'labels|claims', 'languages' => 'ru|en', 'format' => 'json'])
            ->throw()->json('entities', []);

        $host = $website ? FeedFinder::host($website) : null;
        $best = collect($ids)->map(fn ($id) => $entities[$id] ?? null)->filter()->map(function (array $e) use ($host) {
            $types = self::claims($e, 'P31');
            $site = self::claims($e, 'P856')[0] ?? null;
            $score = (array_intersect($types, self::BANK_TYPES) ? 3 : 0) + (self::claims($e, 'P2627') ? 2 : 0)
                + ($host && $site && FeedFinder::host($site) === $host ? 5 : 0);

            return ['e' => $e, 'score' => $score];
        })->filter(fn ($x) => $x['score'] > 0)->sortByDesc('score')->first();
        if (! $best) {
            return ['values' => [], 'message' => 'В Wikidata есть «'.$query.'», но не как банк — заполните вручную.'];
        }

        $e = $best['e'];
        $official = collect(self::claims($e, 'P1448', raw: true))->sortBy(fn ($v) => ($v['language'] ?? '') === 'ru' ? 0 : 1)->first();
        $year = (int) substr(ltrim((string) (self::claims($e, 'P571')[0] ?? ''), '+'), 0, 4);
        $values = array_filter([
            'name' => $e['labels']['ru']['value'] ?? $e['labels']['en']['value'] ?? null,
            'legal_name' => $official['text'] ?? null,
            'website' => self::claims($e, 'P856')[0] ?? null,
            'founded_year' => $year >= 1700 && $year <= 2100 ? $year : null,
            'swift' => strtoupper((string) (self::claims($e, 'P2627')[0] ?? '')) ?: null,
        ]);
        if ($file = self::claims($e, 'P154')[0] ?? null) {
            $logo = $this->saveLogo('https://commons.wikimedia.org/wiki/Special:FilePath/'.rawurlencode(str_replace(' ', '_', $file)).'?width=256', $values['name'] ?? $query);
            if ($logo) {
                $values['logo'] = $logo;
            }
        }

        return ['values' => $values, 'upgrade' => ['logo'], 'message' => 'Wikidata ('.$e['id'].'): '.($values ? self::list($values) : 'нет полезных данных').'.'];
    }

    /**
     * A243 · Юрлицо в GLEIF по рег. номеру страны (registeredAs) или по LEI. Банки обязаны иметь LEI, так что находятся почти все.
     *
     * @return array{values: array, message: string}
     */
    public function byRegistry(string $number, ?string $country = null): array
    {
        $number = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $number));
        if (strlen($number) < 5) {
            throw new RuntimeException('Номер слишком короткий');
        }
        $http = Http::timeout(15)->withUserAgent((string) config('banq.crawl.user_agent'))->acceptJson();
        $records = preg_match('/^[0-9A-Z]{18}[0-9]{2}$/', $number) && ! ctype_digit($number)
            ? array_filter([$http->get(self::GLEIF.'/'.$number)->json('data')])
            : $http->get(self::GLEIF, ['filter[entity.registeredAs]' => $number, 'page[size]' => 10])->throw()->json('data', []);
        $rec = collect($records)->sortBy(fn ($r) => ($r['attributes']['entity']['jurisdiction'] ?? '') === $country ? 0 : 1)->first();
        if (! $rec) {
            return ['values' => [], 'message' => 'В GLEIF нет организации с номером '.$number.'.'];
        }

        $a = $rec['attributes'];
        $e = $a['entity'];
        $name = collect($e['otherNames'] ?? [])->firstWhere('language', 'ru')['name'] ?? $e['legalName']['name'] ?? null;
        $bic = strtoupper((string) ($a['bic'][0] ?? ''));
        $addr = $e['legalAddress'] ?? [];
        $where = trim(implode(', ', array_filter([mb_convert_case(mb_strtolower((string) ($addr['city'] ?? '')), MB_CASE_TITLE), implode(' ', $addr['addressLines'] ?? [])])), ', ');
        $values = array_filter([
            'bin' => ($e['registeredAs'] ?? null) ?: null,
            'legal_name' => $name ? self::legalName($name) : null,
            'swift' => $bic !== '' ? (str_ends_with($bic, 'XXX') ? substr($bic, 0, 8) : $bic) : null,
        ]);
        $extra = array_filter([$where !== '' ? 'адрес: '.$where : null, 'LEI '.$a['lei'], ($e['status'] ?? '') === 'INACTIVE' ? 'запись неактивна' : null]);

        return ['values' => $values, 'message' => 'GLEIF: '.($values['legal_name'] ?? $a['lei']).' · '.implode(' · ', $extra).'.'];
    }

    /** A243 · «АКЦИОНЕРНОЕ ОБЩЕСТВО "БАНК ЦЕНТРКРЕДИТ"» → «АО «Банк Центркредит»». Названия не капсом не трогаем, кроме кавычек. */
    public static function legalName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if ($name === mb_strtoupper($name) && preg_match('/\p{Cyrillic}/u', $name)) {
            $forms = ['ПУБЛИЧНОЕ АКЦИОНЕРНОЕ ОБЩЕСТВО' => 'ПАО', 'НЕПУБЛИЧНОЕ АКЦИОНЕРНОЕ ОБЩЕСТВО' => 'НАО', 'АКЦИОНЕРНОЕ ОБЩЕСТВО' => 'АО',
                'ДОЧЕРНИЙ БАНК АКЦИОНЕРНОЕ ОБЩЕСТВО' => 'ДБ АО', 'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ' => 'ООО', 'ТОВАРИЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ' => 'ТОО'];
            $prefix = '';
            foreach ($forms as $long => $short) {
                if (str_starts_with($name, $long.' ')) {
                    $prefix = $short.' ';
                    $name = trim(mb_substr($name, mb_strlen($long)));
                    break;
                }
            }
            $name = preg_replace_callback('/(^|[\s"«(-])(\p{L})(\p{L}*)/u', fn ($m) => $m[1].$m[2].mb_strtolower($m[3]), $name);
            $name = $prefix.$name;
        }

        return preg_replace('/"([^"]+)"/u', '«$1»', $name);
    }

    /** Значения свойства Wikidata: строки / Q-идентификаторы / время; raw — значения как есть (для monolingualtext). */
    private static function claims(array $e, string $prop, bool $raw = false): array
    {
        return collect($e['claims'][$prop] ?? [])
            ->reject(fn ($c) => ($c['rank'] ?? '') === 'deprecated')
            ->map(fn ($c) => $c['mainsnak']['datavalue']['value'] ?? null)->filter()
            ->map(fn ($v) => $raw ? $v : (is_array($v) ? ($v['id'] ?? $v['time'] ?? $v['text'] ?? null) : $v))
            ->filter()->values()->all();
    }

    /** Скачать картинку логотипа в public/uploads/banks (A244 · общий загрузчик App\Support\RemoteImage). */
    public function saveLogo(string $url, string $name): ?string
    {
        return \App\Support\RemoteImage::store($url, 'uploads/banks', $name);
    }

    private static function list(array $values): string
    {
        $labels = ['website' => 'сайт', 'name' => 'название', 'short_name' => 'короткое имя', 'legal_name' => 'юр. название', 'description' => 'описание',
            'brand_color' => 'цвет', 'phone' => 'телефон', 'logo' => 'логотип', 'founded_year' => 'год основания', 'swift' => 'SWIFT', 'bin' => 'БИН'];

        return implode(', ', array_map(fn ($k) => $labels[$k] ?? $k, array_keys($values)));
    }
}
