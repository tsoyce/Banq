<?php

namespace App\Support\Blog;

use App\Models\Post;
use App\Services\Banks\BankDirectory;
use App\Services\Deposits\DepositCatalog;
use App\Services\Deposits\DepositFilters;
use App\Services\Ratings\AuthorSubjects;
use Illuminate\Database\Eloquent\Model;

/**
 * A578 · Живая карточка продукта в тексте публикации — одни данные на три вида:
 * строка (row, как было с A37), большая карточка (card) и таблица сравнения (compare).
 * Здесь же правило «показывать ли»: скрытый банк, выключенный продукт, неопубликованный рейтинг — вставки нет.
 *
 * @phpstan-type Card array{type: string, url: string, kind: string, title: string, sub: ?string, mark: ?string, plastic: ?string, img: ?string, figures: list<array{0: string, 1: string, 2: bool}>, cta: string, chips: list<string>}
 */
class EmbedCard
{
    /** Что можно вставить карточкой. youtube — отдельная вставка (видео). */
    public const TYPES = ['bank', 'deposit', 'card', 'package', 'payment_system', 'card_tier', 'loan', 'perk', 'author_rating'];

    public const VIEWS = ['row', 'card'];

    /** @return Card|null */
    public static function for(string $type, string $slug): ?array
    {
        if (! in_array($type, self::TYPES, true)) {
            return null;
        }
        $m = Post::resolveLink($type.':'.$slug);

        return $m ? self::make($type, $m) : null;
    }

    /** @return Card|null */
    public static function make(string $type, Model $m): ?array
    {
        $bankOk = fn () => $m->bank?->status === 'active';
        $pct = fn ($v) => $v === null ? '—' : rate_format($v);
        $base = ['type' => $type, 'mark' => null, 'plastic' => null, 'img' => null, 'sub' => null, 'figures' => [], 'chips' => []];

        $c = match ($type) {
            'bank' => $m->status !== 'active' ? null : (function () use ($m, $base) {
                $s = app(BankDirectory::class)->for($m);

                return [...$base, 'url' => route('banks.show', $m), 'kind' => 'Банк', 'title' => $m->displayName(), 'mark' => (string) $m->markHtml('embed-mark'),
                    'sub' => trim(($m->country?->name ?? '').($m->is_state ?? false ? ' · государственный' : '')) ?: null,
                    'figures' => array_values(array_filter([
                        ['вкладов', (string) ($s['offers'] ?? 0), false],
                        ($s['best'] ?? null) ? ['ставка до', rate_format($s['best']->rate), true] : null,
                        ['карт', (string) $m->cards()->where('is_active', true)->count(), false],
                    ])), 'cta' => 'Всё о банке'];
            })(),
            'deposit' => ! ($m->is_active && $bankOk()) ? null : (function () use ($m, $base, $pct) {
                $r = app(DepositCatalog::class)->bestRate($m, new DepositFilters);

                return [...$base, 'url' => route('deposits.show', $m), 'kind' => 'Вклад · '.$m->type->label(), 'title' => $m->name, 'mark' => (string) $m->bank->markHtml('embed-mark'),
                    'sub' => $m->bank->displayName(),
                    'figures' => array_values(array_filter([
                        ['ставка', $r ? $pct($r->rate) : '—', (bool) $r],
                        $r?->effective_rate ? ['ГЭСВ', $pct($r->effective_rate), false] : null,
                        $r?->term_months ? ['срок', $r->term_months.' мес', false] : null,
                        $r?->amount_from ? ['от', money_format((float) $r->amount_from, currency_symbol($m->bank->country?->currency)), false] : null,
                    ])), 'cta' => 'Условия вклада'];
            })(),
            'card' => ! ($m->is_active && $bankOk()) ? null : [...$base, 'url' => route('cards.show', $m), 'kind' => trim(($m->kind?->label() ?? '').' карта'), 'title' => $m->name,
                'plastic' => $m->swatch(), 'sub' => $m->bank?->displayName().(($n = $m->networks()->first()) ? ' · '.($n['tier']?->name ?? $n['system']->name) : ''),
                'figures' => $m->keyFigures(), 'cta' => 'Условия карты'],
            'package' => ! $m->is_active ? null : [...$base, 'url' => route('packages.show', $m), 'kind' => 'Пакет услуг · '.$m->segmentLabel(), 'title' => $m->name,
                'mark' => $m->bank ? (string) $m->bank->markHtml('embed-mark') : null, 'sub' => $m->bank?->displayName(),
                'figures' => [['в месяц', $m->monthly_fee === null ? '—' : ((float) $m->monthly_fee === 0.0 ? 'бесплатно' : money_format((float) $m->monthly_fee, currency_symbol($m->bank?->country?->currency))), (float) $m->monthly_fee === 0.0 && $m->monthly_fee !== null],
                    ['карт в пакете', (string) $m->cards()->count(), false]], 'cta' => 'Состав пакета'],
            'payment_system' => ! $m->is_active ? null : [...$base, 'url' => route('payment-systems.show', $m), 'kind' => 'Платёжная система · '.$m->scopeLabel(), 'title' => $m->displayName(),
                'plastic' => $m->gradient(), 'sub' => $m->founded_year ? 'с '.$m->founded_year.' года' : null,
                'figures' => [['уровней карт', (string) $m->tiers()->count(), false]], 'cta' => 'Уровни и привилегии'],
            'card_tier' => ! ($m->is_active && $m->paymentSystem?->is_active) ? null : [...$base, 'url' => route('payment-systems.show', $m->paymentSystem).'#tier-'.$m->code,
                'kind' => 'Уровень карты · '.$m->segmentLabel(), 'title' => $m->name, 'img' => $m->badgeUrl(), 'plastic' => $m->badgeUrl() ? null : $m->paymentSystem->gradient(),
                'sub' => $m->paymentSystem->displayName(), 'chips' => array_slice(array_map(fn ($p) => \App\Models\CardTier::splitPrivilege((string) $p)[0], (array) $m->privileges), 0, 3),
                'figures' => [['привилегий', (string) count((array) $m->privileges), false], ['карт в каталоге', (string) $m->cards()->count(), false]], 'cta' => 'Привилегии уровня'],
            'loan' => ! ($m->is_active && $bankOk()) ? null : [...$base, 'url' => route('loans.show', $m), 'kind' => 'Кредит · '.$m->kind->label(), 'title' => $m->name,
                'mark' => $m->bank ? (string) $m->bank->markHtml('embed-mark') : null, 'sub' => $m->bank?->displayName(),
                'figures' => [['ставка', $m->rate_from !== null ? 'от '.rate_format($m->rate_from) : $m->rateLabel(), true], ['сумма', $m->amountLabel(), false], ['срок', $m->termLabel(), false]], 'cta' => 'Условия кредита'],
            'perk' => ! $m->is_active ? null : [...$base, 'url' => $m->url(), 'kind' => 'Плюшка · '.$m->kindLabel(), 'title' => $m->displayName(), 'img' => $m->logoUrl(),
                'sub' => $m->provider ?: null, 'chips' => array_slice(array_values(array_filter((array) $m->highlights, 'is_string')), 0, 3),
                'figures' => [['где есть', (string) $m->links()->count(), false]], 'cta' => 'Подробнее'],
            'author_rating' => ! $m->isPublished() ? null : (function () use ($m, $base) {
                $top = $m->ranked()->filter(fn ($e) => $e->place !== null)->take(3)->values();

                return [...$base, 'url' => $m->url(), 'kind' => 'Авторский рейтинг', 'title' => $m->title, 'sub' => count($m->criteriaList()).' '.plural(count($m->criteriaList()), 'критерий', 'критерия', 'критериев'),
                    'chips' => $top->map(fn ($e) => $e->place.'. '.AuthorSubjects::name($e->rateable))->all(),
                    'figures' => $top->isEmpty() ? [] : [['лидер', AuthorSubjects::name($top[0]->rateable), true]], 'cta' => 'Весь рейтинг'];
            })(),
            default => null,
        };
        if ($c) { // A578 · «карт в каталоге 0», «где есть 0» — пустые счётчики не показываем: читатель видит дыру, а не цифру
            $c['figures'] = array_values(array_filter($c['figures'], fn ($f) => $f[1] !== '0'));
        }

        return $c;
    }
}
