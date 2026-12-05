<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Notifications\ReviewModerated;
use App\Services\Reviews\ReviewFlags;
use App\Services\Reviews\ReviewTargets;
use App\Support\AdminScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * A18 · Модерация отзывов: очередь, одобрить / отклонить с причиной, ответ банка, удаление.
 * A90 · Любой предмет; вкладки «на модерации / жалобы / опубликован / отклонён», фильтр по виду, меткам и поиску,
 * страна — из плашки админки (AdminScope, сотрудник видит только свои страны); метки ReviewFlags, жалобы читателей,
 * правка текста модератором, готовые причины отказа, массовые действия.
 */
class ReviewController extends Controller
{
    public const TABS = ['pending' => 'На модерации', 'reported' => 'Жалобы', 'approved' => 'Опубликованы', 'rejected' => 'Отклонены'];

    public function __construct(private AdminScope $scope) {}

    private function query(bool $selection = true): Builder
    {
        return $this->scope->apply(Review::query(), 'country_id', nullable: true, selection: $selection);
    }

    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('status'), self::TABS) ? $request->query('status') : 'pending';
        $type = ReviewTargets::has($request->query('type')) ? $request->query('type') : null;
        $flagged = $request->boolean('flagged');
        $q = trim((string) $request->query('q'));

        $list = $this->query()
            ->when($tab === 'reported', fn ($w) => $w->where('reports', '>', 0), fn ($w) => $w->where('status', $tab))
            ->when($type, fn ($w) => $w->where('reviewable_type', $type))
            ->when($flagged, fn ($w) => $w->whereNotNull('flags'))
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('title', 'like', "%{$q}%")->orWhere('body', 'like', "%{$q}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"))))
            ->with(['user' => fn ($u) => $u->withCount(['reviews', 'reviews as rejected_count' => fn ($r) => $r->where('status', 'rejected')]), 'bank', 'reviewable', 'country', 'reporters'])
            ->orderBy($tab === 'pending' ? 'updated_at' : ($tab === 'reported' ? 'reports' : 'moderated_at'), $tab === 'pending' ? 'asc' : 'desc')
            ->orderByDesc('id')
            ->paginate(20)->withQueryString();

        $counts = $this->query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $counts['reported'] = $this->query()->where('reports', '>', 0)->count();

        return view('admin.reviews.index', [
            'status' => $tab,
            'type' => $type,
            'flagged' => $flagged,
            'q' => $q,
            'reviews' => $list,
            'counts' => $counts,
            'typeCounts' => $this->query()->when($tab === 'reported', fn ($w) => $w->where('reports', '>', 0), fn ($w) => $w->where('status', $tab))
                ->selectRaw('reviewable_type, count(*) as c')->groupBy('reviewable_type')->pluck('c', 'reviewable_type'),
        ]);
    }

    public function update(Request $request, Review $review): RedirectResponse
    {
        $this->authorizeScope($review);
        $data = $request->validate([
            'action' => ['required', 'in:approve,reject,reply,edit,clear_reports'],
            'reject_reason' => ['nullable', 'required_if:action,reject', 'string', 'max:255'],
            'reply' => ['nullable', 'string', 'max:3000'],
            'reply_author' => ['nullable', 'string', 'max:120'],
            'title' => ['nullable', 'required_if:action,edit', 'string', 'min:3', 'max:160'],
            'body' => ['nullable', 'required_if:action,edit', 'string', 'max:5000'],
            'pros' => ['nullable', 'string', 'max:1000'],
            'cons' => ['nullable', 'string', 'max:1000'],
        ], ['reject_reason.required_if' => 'Укажите причину — её увидит автор.']);

        $hadReply = (string) $review->reply;
        $changes = match ($data['action']) {
            'reply' => ['reply' => $data['reply'] ?? null, 'reply_author' => $data['reply_author'] ?? null],
            'edit' => ['title' => $data['title'], 'body' => $data['body'], 'pros' => $data['pros'] ?? null, 'cons' => $data['cons'] ?? null, 'edited_by_moderator' => true],
            'clear_reports' => $this->clearReports($review),
            default => $this->decision($review, $data['action'], $data['reject_reason'] ?? null, $request->user()->id),
        };
        $review->update($changes);
        if ($data['action'] === 'edit') {
            $review->update(['flags' => ReviewFlags::detect($review) ?: null]);
        }
        $this->notifyAuthor($review, $data['action'], $hadReply);

        return back()->with('status', match ($data['action']) {
            'approve' => 'Отзыв опубликован',
            'reject' => 'Отзыв отклонён',
            'edit' => 'Текст поправлен — на сайте будет пометка «поправлен модератором»',
            'clear_reports' => 'Жалобы сняты',
            default => 'Ответ сохранён',
        });
    }

    /** Массовые действия по отмеченным: опубликовать, отклонить с одной причиной, удалить. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['approve', 'reject', 'delete'])],
            'reject_reason' => ['nullable', 'required_if:action,reject', 'string', 'max:255'],
        ], ['ids.required' => 'Отметьте отзывы.', 'reject_reason.required_if' => 'Укажите причину — её увидят авторы.']);

        $reviews = $this->query(selection: false)->whereKey($data['ids'])->with('user')->get();
        foreach ($reviews as $review) {
            if ($data['action'] === 'delete') {
                $review->delete();

                continue;
            }
            $review->update($this->decision($review, $data['action'], $data['reject_reason'] ?? null, $request->user()->id));
            $this->notifyAuthor($review, $data['action'], (string) $review->reply);
        }

        $n = $reviews->count();

        return back()->with('status', match ($data['action']) {
            'approve' => 'Опубликовано: '.$n,
            'reject' => 'Отклонено: '.$n,
            default => 'Удалено: '.$n,
        });
    }

    private function decision(Review $review, string $action, ?string $reason, int $moderator): array
    {
        $approve = $action === 'approve';

        return [
            'status' => $approve ? 'approved' : 'rejected',
            'reject_reason' => $approve ? null : $reason,
            'moderated_by' => $moderator,
            'moderated_at' => now(),
            'published_at' => $approve ? ($review->published_at ?? now()) : $review->published_at,
        ] + ($approve ? $this->clearReports($review) : []);
    }

    /** Модератор посмотрел жалобы: обнулить счётчик, снять метку (сами жалобы остаются — повторно тот же читатель не пожалуется). */
    private function clearReports(Review $review): array
    {
        return ['reports' => 0, 'flags' => array_values(array_diff((array) $review->flags, ['reported'])) ?: null];
    }

    /** A28 · Письмо автору — только если он включил это в кабинете; сбой почты не ломает модерацию. */
    private function notifyAuthor(Review $review, string $action, string $hadReply): void
    {
        $user = $review->user;
        $event = match (true) {
            $action === 'approve' => 'approved',
            $action === 'reject' => 'rejected',
            $action === 'reply' && $review->reply && $review->reply !== $hadReply => 'reply',
            default => null,
        };
        $pref = $event === 'reply' ? 'review_reply' : 'review_status';
        if (! $event || ! $user || ! $user->email || ! $user->wants($pref)) { // A281 · у пришедших из SSO почты может не быть
            return;
        }
        try {
            $user->notify(new ReviewModerated($review, $event));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function destroy(Review $review): RedirectResponse
    {
        $this->authorizeScope($review);
        $review->delete();

        return back()->with('status', 'Отзыв удалён');
    }

    /** Сотрудник с ограничением по странам не трогает отзывы чужих стран. */
    private function authorizeScope(Review $review): void
    {
        abort_unless($this->query(selection: false)->whereKey($review->id)->exists(), 404);
    }
}
