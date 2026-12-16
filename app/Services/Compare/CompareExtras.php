<?php

namespace App\Services\Compare;

use App\Models\AuthorRating;
use App\Models\AuthorRatingEntry;
use App\Models\Perk;
use App\Services\Perks\PerkFinder;
use App\Services\Ratings\AuthorSubjects;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A440 · Общие строки для любого вида сравнения: авторские рейтинги (A300) и плюшки (A305).
 * Вид продукта их не описывает: что оценено и что дают — видно по самим записям.
 * Формат строк — как у CompareType::rows(); рисует compare/_rows.
 */
class CompareExtras
{
    public function __construct(private PerkFinder $perks) {}

    /** Все общие строки: сначала авторские рейтинги, потом плюшки. */
    public function rows(Collection $items): array
    {
        return [...$this->authorRows($items), ...$this->perkRows($items)];
    }

    /**
     * Опубликованные авторские рейтинги, где оценён хоть один из предметов: итог и баллы по критериям.
     */
    public function authorRows(Collection $items): array
    {
        $first = $items->first();
        $subject = $first ? AuthorSubjects::typeOf($first) : null;
        if (! $subject) {
            return [];
        }
        $ratings = AuthorRating::query()->published()->forCountry()->where('subject', $subject)->ordered()->get();
        if ($ratings->isEmpty()) {
            return [];
        }
        $entries = AuthorRatingEntry::query()->whereIn('author_rating_id', $ratings->pluck('id'))
            ->where('rateable_type', $first->getMorphClass())->whereIn('rateable_id', $items->map->getKey())
            ->whereNotNull('total')->get()->groupBy('author_rating_id');

        $rows = [];
        foreach ($ratings as $r) {
            $byItem = ($entries[$r->id] ?? collect())->keyBy('rateable_id');
            if ($byItem->isEmpty()) {
                continue;
            }
            $entry = fn (Model $m): ?AuthorRatingEntry => $byItem[$m->getKey()] ?? null;
            $rows[] = ['label' => $r->title, 'value' => fn (Model $m) => ($e = $entry($m)) ? $r->fmt($e->total).' из '.$r->scale : '—',
                'num' => fn (Model $m) => $entry($m)?->total, 'dir' => 'max', 'big' => true, 'link' => $r->url()];
            foreach ($r->criteriaList() as $c) {
                $rows[] = ['label' => $c['label'], 'value' => fn (Model $m) => score_format($entry($m)?->scoreOf($c['key']), $r->scale >= 100 ? 0 : 1),
                    'num' => fn (Model $m) => $entry($m)?->scoreOf($c['key']), 'dir' => 'max', 'small' => true];
            }
        }

        return $rows ? [['group' => 'Авторские рейтинги'], ...$rows] : [];
    }

    /**
     * Плюшки — строка на каждую, что есть хоть у одного: условия, «через Visa Signature» или «—».
     * Бизнес-залы, страховки и прочее идут в порядке видов Perk::KINDS.
     */
    public function perkRows(Collection $items): array
    {
        $first = $items->first();
        if (! $first || ! in_array(AuthorSubjects::typeOf($first), Perk::LINKABLE, true)) {
            return [];
        }
        $found = $items->mapWithKeys(fn (Model $m) => [$m->getKey() => $this->perks->forModel($m)->keyBy(fn ($x) => $x['perk']->id)]);
        $all = $found->flatMap(fn ($list) => $list->all())
            ->unique(fn ($x) => $x['perk']->id)
            ->sortBy(fn ($x) => [array_search($x['perk']->kind, array_keys(Perk::KINDS), true), $x['perk']->sort, $x['perk']->name])
            ->values();
        if ($all->isEmpty()) {
            return [];
        }

        $rows = [['group' => 'Плюшки']];
        foreach ($all as $x) {
            $p = $x['perk'];
            $cell = fn (Model $m) => $found[$m->getKey()][$p->id] ?? null;
            $rows[] = ['label' => $p->name, 'link' => $p->url(),
                'value' => fn (Model $m) => ($c = $cell($m)) ? (implode(' · ', array_filter([$c['terms'], $c['via']])) ?: '✓') : '—',
                // безлимит лучше счётного доступа, любой доступ лучше никакого
                'num' => fn (Model $m) => ($c = $cell($m)) ? ($c['unlimited'] ? 2 : 1) : 0, 'dir' => 'max', 'small' => true];
        }

        return $rows;
    }
}
