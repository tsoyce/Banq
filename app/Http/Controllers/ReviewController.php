<?php

namespace App\Http\Controllers;

use App\Models\Bank;
use App\Models\Review;
use App\Services\Reviews\ReviewFlags;
use App\Services\Reviews\ReviewStats;
use App\Services\Reviews\ReviewTargets;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * A18 · Отзывы пользователей (народный рейтинг). Один отзыв на предмет от пользователя:
 * повторная отправка — правка, которая снова уходит на модерацию. «Полезно» — один голос на отзыв.
 * A90 · Предмет — любая сущность из ReviewTargets (/reviews/{type}/{slug}); оценки по критериям, плюсы и минусы,
 * «рекомендую», стаж клиента, жалобы читателей, лента всех отзывов /reviews.
 */
class ReviewController extends Controller
{
    /** Лента отзывов страны: фильтр по виду предмета, оценке, сортировка. */
    public function index(Request $request, ReviewStats $stats): View
    {
        $type = ReviewTargets::has($request->query('type')) ? $request->query('type') : null;
        $score = in_array((int) $request->query('score'), [1, 2, 3, 4, 5], true) ? (int) $request->query('score') : null;
        $sort = $request->query('sort') === 'helpful' ? 'helpful' : 'new';

        $base = Review::query()->approved()->inCountry();
        $reviews = (clone $base)->with(['user', 'bank', 'reviewable'])
            ->when($type, fn ($q) => $q->where('reviewable_type', $type))
            ->when($score, fn ($q) => $q->where('score', $score))
            ->withExists(['voters as voted' => fn ($q) => $q->whereKey($request->user()?->id ?? 0)])
            ->withExists(['reporters as reported' => fn ($q) => $q->whereKey($request->user()?->id ?? 0)])
            ->orderByDesc($sort === 'helpful' ? 'helpful' : 'published_at')->orderByDesc('id')
            ->paginate(15)->withQueryString();

        return view('reviews.index', [
            'reviews' => $reviews,
            'type' => $type,
            'score' => $score,
            'sort' => $sort,
            'counts' => (clone $base)->selectRaw('reviewable_type, count(*) as c')->groupBy('reviewable_type')->pluck('c', 'reviewable_type'),
            'total' => (clone $base)->count(),
            'leaders' => collect(ReviewTargets::TYPES)->keys()->mapWithKeys(fn ($t) => [$t => $this->leaders($stats, $t, 3)])->filter(fn ($l) => $l->isNotEmpty()),
        ]);
    }

    /** Народный рейтинг вида: /ratings/people/{type}. */
    public function board(Request $request, ReviewStats $stats, string $type = 'bank'): View
    {
        abort_unless(ReviewTargets::has($type), 404);

        return view('ratings.people', [
            'type' => $type,
            'meta' => ReviewTargets::meta($type),
            'rows' => $this->leaders($stats, $type),
            'counts' => collect(ReviewTargets::TYPES)->keys()->mapWithKeys(fn ($t) => [$t => $stats->board($t)->count()]),
            'prior' => ['C' => config('banq.ratings.people_prior_weight'), 'm' => config('banq.ratings.people_prior_mean')],
        ]);
    }

    /** Лидеры вида: [model, stats] — только предметы, открытые на сайте. */
    private function leaders(ReviewStats $stats, string $type, ?int $limit = null)
    {
        $board = $stats->board($type);
        if ($board->isEmpty()) {
            return collect();
        }
        $class = ReviewTargets::meta($type)['class'];
        $models = ReviewTargets::visible($type, $class::query())->whereKey($board->keys())
            ->when($type !== 'bank' && $type !== 'payment_system', fn ($q) => $q->with('bank'))->get()->keyBy('id');
        $rows = $board->filter(fn ($s, $id) => $models->has($id))->map(fn ($s, $id) => ['model' => $models[$id], 'stats' => $s])->values();

        return $limit ? $rows->take($limit) : $rows;
    }

    /** A18 · Старый адрес формы банка — тот же обработчик. */
    public function storeBank(Request $request, Bank $bank): RedirectResponse
    {
        return $this->save($request, 'bank', $bank);
    }

    public function store(Request $request, string $type, string $slug): RedirectResponse
    {
        $target = ReviewTargets::find($type, $slug);
        abort_unless($target, 404);

        return $this->save($request, $type, $target);
    }

    private function save(Request $request, string $type, Model $target): RedirectResponse
    {
        abort_unless(ReviewTargets::isVisible($target), 404);
        $criteria = array_keys(ReviewTargets::criteria($type));
        $data = $request->validate([
            'score' => ['required', 'integer', 'between:1,5'],
            'title' => ['required', 'string', 'min:5', 'max:160'],
            'body' => ['required', 'string', 'min:'.config('banq.ratings.review_min_length', 80), 'max:5000'],
            'pros' => ['nullable', 'string', 'max:1000'],
            'cons' => ['nullable', 'string', 'max:1000'],
            'recommend' => ['nullable', 'in:0,1'],
            'usage' => ['nullable', Rule::in(array_keys(ReviewTargets::USAGE))],
            'criteria' => ['nullable', 'array'],
            'criteria.*' => ['nullable', 'integer', 'between:1,5'],
        ], [
            'score.required' => 'Поставьте оценку от 1 до 5.',
            'body.min' => 'Расскажите подробнее — хотя бы :min символов.',
        ]);
        $data['criteria'] = array_filter(array_intersect_key(array_map('intval', (array) ($data['criteria'] ?? [])), array_flip($criteria))) ?: null;
        $data['recommend'] = isset($data['recommend']) ? (bool) $data['recommend'] : null;

        $review = Review::firstOrNew(['user_id' => $request->user()->id, 'reviewable_type' => $type, 'reviewable_id' => $target->getKey()]);
        $review->fill($data + ['status' => 'pending', 'reject_reason' => null, 'moderated_by' => null, 'moderated_at' => null, 'edited_by_moderator' => false, 'ip' => $request->ip()]);
        $review->setRelation('user', $request->user());
        $review->flags = ReviewFlags::detect($review) ?: null;
        $review->save();

        return redirect()->to(ReviewTargets::url($target).'#review-form')->with('review_status', 'Спасибо! Отзыв появится после проверки модератором.');
    }

    public function vote(Request $request, Review $review): RedirectResponse
    {
        abort_unless($review->status === 'approved', 404);
        $user = $request->user();

        if ($review->user_id !== $user->id) {
            $changes = $review->voters()->toggle([$user->id => ['created_at' => now()]]);
            $review->increment('helpful', count($changes['attached']) - count($changes['detached']));
        }

        return redirect()->to(url()->previous($review->targetUrl() ?? route('reviews.index')).'#review-'.$review->id);
    }

    /** A90 · Жалоба читателя: одна от пользователя; 3 жалобы — отзыв снимается с публикации до решения модератора. */
    public function report(Request $request, Review $review): RedirectResponse
    {
        abort_unless($review->status === 'approved', 404);
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(Review::REPORT_REASONS))],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $user = $request->user();
        $back = url()->previous($review->targetUrl() ?? route('reviews.index')).'#review-'.$review->id;
        if ($review->user_id === $user->id || $review->reporters()->whereKey($user->id)->exists()) {
            return redirect()->to($back)->with('review_status', 'Жалоба уже учтена.');
        }

        DB::transaction(function () use ($review, $user, $data) {
            $review->reporters()->attach($user->id, $data + ['created_at' => now()]);
            $review->increment('reports');
            $flags = array_values(array_unique([...(array) $review->flags, 'reported']));
            $changes = ['flags' => $flags];
            if ($review->reports >= (int) config('banq.ratings.reports_to_hide', 3)) {
                $changes['status'] = 'pending'; // снова в очередь — модератор решит
            }
            $review->update($changes);
        });

        return redirect()->to($back)->with('review_status', 'Спасибо, модератор посмотрит отзыв.');
    }
}
