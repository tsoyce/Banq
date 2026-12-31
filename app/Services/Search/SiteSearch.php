<?php

namespace App\Services\Search;

use App\Models\AuthorRating;
use App\Models\Bank;
use App\Models\Card;
use App\Models\CardTier;
use App\Models\DepositProduct;
use App\Models\Loan;
use App\Models\NewsItem;
use App\Models\Page;
use App\Models\PaymentSystem;
use App\Models\Perk;
use App\Models\Post;
use App\Models\ServicePackage;
use App\Support\CurrentCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A270 · Поиск по витрине: журнал, банки, карты, вклады, кредиты, пакеты, платёжные системы и уровни карт,
 * новости рынка, страницы. Только опубликованное и активное.
 *
 * Как ищет: запрос режется на слова (до 6), каждое слово должно найтись хоть в одном поле записи
 * (у продукта — и в названии его банка: «халык золотая» найдёт карту Halyk). Регистр и ё/е не важны
 * на любой БД, «кэшбэк» = «кешбек»: на SQLite встроенный LOWER() не знает кириллицу, поэтому регистрируется banq_fold().
 * Банки и платёжные системы (их мало) сверяются в PHP — так работают и алиасы, которые JSON хранит
 * как \uXXXX. Если ничего не нашлось — повтор в другой раскладке ([fksr → халык) и латиницей (халык → halyk).
 *
 * Порядок: совпадение с начала названия → в названии → в остальном тексте; банк текущей страны выше.
 */
class SiteSearch
{
    /** Ключ → [подпись группы, иконка]. Порядок — для вкладок и при равных очках. */
    public const TYPES = [
        'banks' => ['Банки', 'bank'],
        'posts' => ['Журнал', 'pen'],
        'cards' => ['Карты', 'card'],
        'deposits' => ['Вклады', 'piggy'],
        'loans' => ['Кредиты', 'loan'],
        'packages' => ['Пакеты услуг', 'layers'],
        'systems' => ['Платёжные системы', 'globe'],
        'perks' => ['Плюшки', 'plane'], // A364 · бизнес-залы, страховки — страницы были, а поиск их не знал
        'ratings' => ['Авторские рейтинги', 'crown'], // A364
        'news' => ['Новости рынка', 'news'],
        'pages' => ['Страницы', 'info'],
    ];

    public const MAX_WORDS = 6;

    private const EN = 'qwertyuiop[]asdfghjkl;\'zxcvbnm,.`';

    private const RU = 'йцукенгшщзхъфывапролджэячсмитьбюё';

    private ?Collection $banks = null;

    private ?Collection $systems = null;

    private array $words = [];

    public function __construct(private CurrentCountry $country) {}

    /** Нормализация для сравнения: нижний регистр, ё и э → е («кэшбэк» = «кешбек»), пробелы схлопнуты. */
    public static function fold(?string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', strtr(mb_strtolower((string) $s), ['ё' => 'е', 'э' => 'е'])));
    }

    /** Слова запроса (уже нормализованные). Однобуквенные отбрасываются, если есть слова длиннее. */
    public static function words(string $q): array
    {
        $w = array_values(array_unique(preg_split('/[\s,.;:!?«»"()\/]+/u', self::fold($q), -1, PREG_SPLIT_NO_EMPTY)));
        $long = array_values(array_filter($w, fn ($x) => mb_strlen($x) > 1));

        return array_slice($long ?: $w, 0, self::MAX_WORDS);
    }

    /** Тот же текст в другой раскладке клавиатуры (латиница ↔ кириллица), null — если менять нечего. */
    public static function swapLayout(string $q): ?string
    {
        $q = mb_strtolower($q);
        $en = mb_str_split(self::EN);
        $ru = mb_str_split(self::RU);
        $latin = preg_match_all('/[a-z]/', $q);
        $cyr = preg_match_all('/\p{Cyrillic}/u', $q);
        if (! $latin && ! $cyr) {
            return null;
        }
        $map = $latin >= $cyr ? array_combine($en, $ru) : array_combine($ru, $en);
        $out = strtr($q, $map);

        return $out !== $q ? $out : null;
    }

    /** Кириллица → латиница, как пишут названия банков (Халык → halyk, Каспи → kaspi); null — если кириллицы нет. */
    public static function translit(string $q): ?string
    {
        $q = mb_strtolower($q);
        if (! preg_match('/\p{Cyrillic}/u', $q)) {
            return null;
        }

        return strtr($q, ['а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'i',
            'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
            'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu',
            'я' => 'ya', 'ә' => 'a', 'ғ' => 'g', 'қ' => 'k', 'ң' => 'n', 'ө' => 'o', 'ұ' => 'u', 'ү' => 'u', 'һ' => 'h', 'і' => 'i']);
    }

    /**
     * Найти. $only — записи только этой группы (вкладка страницы поиска; счётчики — всех), $per — записей на группу.
     * Ответ: ['q', 'words', 'swapped' => другой вариант запроса, по которому нашлось (раскладка, латиница), или null, 'total', 'groups' => [ключ => [...]]],
     * группы отсортированы по лучшему совпадению.
     */
    public function search(string $q, ?string $only = null, int $per = 5): array
    {
        $q = trim(mb_substr($q, 0, 120));
        $res = $this->run($q, $only, $per);
        if ($res['total'] === 0) { // не та раскладка («[fksr») или кириллицей то, что записано латиницей («халык» → halyk)
            $swap = self::swapLayout($q);
            foreach (array_unique(array_filter([$swap, self::translit($q), $swap ? self::translit($swap) : null])) as $alt) {
                $again = $this->run($alt, $only, $per);
                if ($again['total'] > 0) {
                    return ['swapped' => $alt] + $again;
                }
            }
        }

        return ['swapped' => null] + $res;
    }

    private function run(string $q, ?string $only, int $per): array
    {
        $this->words = self::words($q);
        $groups = [];
        if (! $this->words) {
            return ['q' => $q, 'words' => [], 'total' => 0, 'groups' => []];
        }
        $this->registerFold();
        $only = $only && isset(self::TYPES[$only]) ? $only : null;
        $total = 0;
        foreach (array_keys(self::TYPES) as $i => $type) { // считаются все группы — для вкладок; записи — только нужных
            $query = $this->query($type);
            $count = (clone $query)->count();
            if (! $count) {
                continue;
            }
            // кандидатов берём с запасом: очки считаются в PHP, лучшее не должно остаться за лимитом
            $items = $only && $only !== $type ? [] : $this->order($type, $query)->limit(max($per * 4, 40))->get()
                ->map(fn (Model $m) => $this->item($type, $m))
                ->sortByDesc('score')->take($per)->values()->all();
            $total += $count;
            $groups[$type] = ['key' => $type, 'label' => self::TYPES[$type][0], 'icon' => self::TYPES[$type][1], 'count' => $count,
                'best' => $items[0]['score'] ?? 0, 'pos' => $i, 'items' => $items];
        }
        uasort($groups, fn ($a, $b) => [$b['best'], $a['pos']] <=> [$a['best'], $b['pos']]);

        return ['q' => $q, 'words' => $this->words, 'total' => $total, 'groups' => $groups];
    }

    // ── Запросы ─────────────────────────────────────────────

    private function query(string $type): Builder
    {
        return match ($type) {
            'banks' => Bank::query()->open()->whereIn('id', $this->matchingBanks($this->words))->with('country'),
            'systems' => PaymentSystem::query()->active()->whereIn('id', $this->matchingSystems($this->words))->with(['tiers' => fn ($t) => $t->where('is_active', true)]),
            'cards' => $this->product(Card::query()->active()->whereHas('bank', fn ($b) => $b->open()), ['name']),
            'deposits' => $this->product(DepositProduct::query()->active()->whereHas('bank', fn ($b) => $b->open()), ['name']),
            'loans' => $this->product(Loan::query()->active()->whereHas('bank', fn ($b) => $b->open()), ['name']),
            'packages' => $this->product(ServicePackage::query()->active()->whereHas('bank', fn ($b) => $b->open()), ['name']),
            'posts' => $this->text(Post::query()->published()->with(['section', 'category']), ['title', 'lead', 'body']),
            'pages' => $this->text(Page::query()->published()->where('in_feed', false), ['title', 'lead', 'body']), // в ленте — уже среди публикаций
            'news' => $this->text(NewsItem::query()->published()->with('source'), ['title', 'summary']),
            'perks' => $this->text(Perk::query()->active()->forCountry(), ['name', 'provider', 'summary']),
            'ratings' => $this->text(AuthorRating::query()->published()->forCountry(), ['title', 'lead']),
        };
    }

    private function order(string $type, Builder $q): Builder
    {
        return match ($type) {
            'posts', 'pages', 'news' => $q->orderByDesc('published_at')->orderByDesc('id'),
            // A397 · у вкладов нет колонки sort: SQLite принимал "sort" за строку, MySQL падал — поиск «halyk» отдавал 500
            'deposits' => $q->orderBy('name')->orderBy('id'),
            default => $q->orderBy('sort')->orderBy('id'),
        };
    }

    /** Продукт банка: каждое слово — в названии продукта или в имени/алиасах его банка. Уровни карт тоже ищутся. */
    private function product(Builder $q, array $cols): Builder
    {
        $model = $q->getModel();
        foreach ($this->words as $w) {
            $banks = $this->matchingBanks([$w]);
            $q->where(function (Builder $o) use ($cols, $w, $banks, $model) {
                foreach ($cols as $c) {
                    $this->like($o, $model->qualifyColumn($c), $w, 'or');
                }
                if ($banks) {
                    $o->orWhereIn($model->qualifyColumn('bank_id'), $banks);
                }
                if ($model instanceof Card) { // «visa», «world legend»
                    $o->orWhereHas('tiers', fn ($n) => $this->like($n, 'card_tiers.name', $w));
                    if ($ps = $this->matchingSystems([$w], tiers: false)) {
                        $o->orWhereHas('paymentSystems', fn ($n) => $n->whereIn('payment_systems.id', $ps));
                    }
                }
            });
        }

        return $q->with($model instanceof Card ? ['bank', 'tiers'] : ['bank']);
    }

    /** Публикация: каждое слово — хоть в одном из полей. */
    private function text(Builder $q, array $cols): Builder
    {
        $model = $q->getModel();
        foreach ($this->words as $w) {
            $q->where(function (Builder $o) use ($cols, $w, $model) {
                foreach ($cols as $c) {
                    $this->like($o, $model->qualifyColumn($c), $w, 'or');
                }
            });
        }

        return $q;
    }

    private function like(Builder $q, string $col, string $word, string $boolean = 'and'): Builder
    {
        // экранирование «!»: обратная косая в ESCAPE на MySQL ломает строку
        $esc = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%';

        return $q->whereRaw($this->foldSql($q, $col)." LIKE ? ESCAPE '!'", [$esc], $boolean);
    }

    private function foldSql(Builder $q, string $col): string
    {
        $wrapped = $q->getQuery()->getGrammar()->wrap($col);

        return $q->getConnection()->getDriverName() === 'sqlite'
            ? "banq_fold({$wrapped})"
            : "REPLACE(REPLACE(LOWER({$wrapped}), 'ё', 'е'), 'э', 'е')";
    }

    /** На SQLite LOWER() не понимает кириллицу — своя функция (на каждое соединение, повторный вызов безвреден). */
    private function registerFold(): void
    {
        $conn = DB::connection();
        if ($conn->getDriverName() !== 'sqlite') {
            return;
        }
        $pdo = $conn->getPdo();
        $fn = fn ($s) => $s === null ? null : self::fold((string) $s);
        method_exists($pdo, 'createFunction') ? $pdo->createFunction('banq_fold', $fn, 1) : $pdo->sqliteCreateFunction('banq_fold', $fn, 1);
    }

    // ── Банки и платёжные системы: сверка в PHP ─────────────

    private function matchingBanks(array $words): array
    {
        $this->banks ??= Bank::query()->active()->get(['id', 'name', 'short_name', 'code', 'aliases', 'bin'])
            ->map(fn (Bank $b) => ['id' => $b->id, 'hay' => self::fold(implode(' ', array_filter([$b->name, $b->short_name, $b->code, $b->bin, ...($b->aliases ?? [])])))]);

        return $this->banks->filter(fn ($b) => $this->hasAll($b['hay'], $words))->pluck('id')->all();
    }

    /** $tiers — считать ли совпадением название уровня карты («legend» → Visa). */
    private function matchingSystems(array $words, bool $tiers = true): array
    {
        $this->systems ??= PaymentSystem::query()->active()->with(['tiers' => fn ($t) => $t->where('is_active', true)])->get()
            ->map(fn (PaymentSystem $p) => ['id' => $p->id, 'own' => $own = self::fold(implode(' ', array_filter([$p->name, $p->short_name, $p->code, ...($p->aliases ?? [])]))),
                'hay' => $own.' '.self::fold($p->tiers->pluck('name')->implode(' '))]);

        return $this->systems->filter(fn ($p) => $this->hasAll($tiers ? $p['hay'] : $p['own'], $words))->pluck('id')->all();
    }

    private function hasAll(string $hay, array $words): bool
    {
        foreach ($words as $w) {
            if (! str_contains($hay, $w)) {
                return false;
            }
        }

        return true;
    }

    // ── Карточка результата ─────────────────────────────────

    private function item(string $type, Model $m): array
    {
        $item = match ($type) {
            'banks' => ['title' => $m->displayName(), 'sub' => trim(($m->country?->name ?? '').' · '.$m->kindEnum()->label().($m->short_name && $m->short_name !== $m->name ? ' · '.$m->name : ''), ' ·'),
                'url' => route('banks.show', $m), 'mark' => (string) $m->markHtml('!w-9 !h-9 text-[0.7rem]'), 'country' => $m->country_id],
            'cards' => ['title' => $m->name, 'sub' => $this->bankSub($m, [$m->tiers->first()?->name, $m->segmentLabel()]), 'url' => route('cards.show', $m)] + $this->bankMark($m),
            'deposits' => ['title' => $m->name, 'sub' => $this->bankSub($m, [$m->type?->label()]), 'url' => route('deposits.show', $m)] + $this->bankMark($m),
            'loans' => ['title' => $m->name, 'sub' => $this->bankSub($m, [$m->kind?->label()]), 'url' => route('loans.show', $m)] + $this->bankMark($m),
            'packages' => ['title' => $m->name, 'sub' => $this->bankSub($m, [ServicePackage::SEGMENTS[$m->segment] ?? null]), 'url' => route('packages.show', $m)] + $this->bankMark($m),
            'systems' => $this->systemItem($m),
            'posts' => ['title' => $m->title, 'sub' => trim(($m->section?->name ?? $m->category?->name ?? 'Журнал').' · '.$m->published_at?->translatedFormat('j F Y'), ' ·'),
                'url' => $m->url(), 'snippet' => $this->snippet($m->lead.' '.$m->plainText()), 'image' => $m->coverUrl()],
            'pages' => ['title' => $m->title, 'sub' => 'Страница', 'url' => $m->url(), 'snippet' => $this->snippet($m->plainText())],
            'news' => ['title' => $m->title, 'sub' => trim($m->sourceName().' · '.$m->published_at?->translatedFormat('j F Y'), ' ·'),
                'url' => route('news.go', $m), 'snippet' => $this->snippet((string) $m->summary), 'external' => true],
            'perks' => ['title' => $m->name, 'sub' => trim($m->kindLabel().($m->provider ? ' · '.$m->provider : ''), ' ·'), 'url' => $m->url(), 'snippet' => $this->snippet((string) $m->summary)],
            'ratings' => ['title' => $m->title, 'sub' => 'Авторский рейтинг', 'url' => $m->url(), 'snippet' => $this->snippet((string) $m->lead)],
        };
        $item['type'] = $type;
        $item['score'] = $this->score($item['title'], $item['sub'] ?? '') + (($item['country'] ?? null) && $item['country'] === $this->country->get()?->id ? 3 : 0);
        $item['title_html'] = Highlight::html($item['title'], $this->words);
        if (! empty($item['snippet'])) {
            $item['snippet_html'] = Highlight::html($item['snippet'], $this->words);
        }
        unset($item['country']);

        return $item;
    }

    private function bankSub(Model $m, array $extra): string
    {
        return implode(' · ', array_filter([$m->bank?->displayName(), ...$extra]));
    }

    private function bankMark(Model $m): array
    {
        return $m->bank ? ['mark' => (string) $m->bank->markHtml('!w-9 !h-9 text-[0.7rem]'), 'country' => $m->bank->country_id] : [];
    }

    /** Платёжная система; если запрос — про уровень карты (World Legend), ссылка ведёт к нему на лестнице. */
    private function systemItem(PaymentSystem $p): array
    {
        $tier = $p->tiers->where('is_active', true)->first(fn (CardTier $t) => $this->hasAll(self::fold($t->name), $this->words) && ! $this->hasAll(self::fold($p->name.' '.$p->short_name.' '.$p->code), $this->words));
        $url = route('payment-systems.show', $p);

        return $tier
            ? ['title' => $tier->name, 'sub' => 'Уровень карты · '.$p->displayName(), 'url' => $url.'#tier-'.$tier->code]
            : ['title' => $p->displayName(), 'sub' => trim('Платёжная система · '.$p->scopeLabel(), ' ·'), 'url' => $url];
    }

    private function score(string $title, string $sub): int
    {
        $t = self::fold($title);
        $phrase = implode(' ', $this->words);
        $s = match (true) {
            $t === $phrase => 100,
            str_starts_with($t, $phrase) => 80,
            str_contains($t, $phrase) => 60,
            $this->hasAll($t, $this->words) => 45,
            $this->hasAll($t.' '.self::fold($sub), $this->words) => 30,
            default => 10,
        };
        foreach ($this->words as $w) { // слово целиком, а не кусок другого
            if (preg_match('/(^|[^\p{L}\p{N}])'.preg_quote($w, '/').'/u', $t)) {
                $s += 2;
            }
        }

        return $s;
    }

    /** Отрывок текста вокруг первого найденного слова, ~180 символов. */
    private function snippet(string $text, int $len = 180): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return '';
        }
        $folded = self::fold($text);
        $pos = null;
        foreach ($this->words as $w) {
            $p = mb_strpos($folded, $w);
            if ($p !== false && ($pos === null || $p < $pos)) {
                $pos = $p;
            }
        }
        if ($pos === null || $pos < 60) {
            return Str::limit($text, $len, '…');
        }
        $start = max(0, $pos - 60);
        $cut = mb_substr($text, $start, $len);
        $cut = preg_replace('/^\S*\s/u', '', $cut, 1); // не начинать с обрывка слова

        return '…'.$cut.(mb_strlen($text) > $start + $len ? '…' : '');
    }
}
