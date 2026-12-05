<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuthorRating;
use App\Models\Country;
use App\Services\Ratings\AuthorSubjects;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * A293 · Авторские рейтинги в админке.
 * Список → «Оценки» (таблица: строка — предмет, колонки — критерии, итог считается сразу) и «Настройки»
 * (название, вид предмета, страна, шкала, критерии с весами, подводка, методика, публикация).
 */
class AuthorRatingController extends Controller
{
    public function index(): View
    {
        return view('admin.author-ratings.index', [
            'ratings' => AuthorRating::query()->with('country')->withCount(['entries', 'entries as rated_count' => fn ($q) => $q->whereNotNull('total')])
                ->orderBy('sort')->orderByDesc('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.author-ratings.edit', ['rating' => new AuthorRating(['scale' => 10, 'subject' => 'bank', 'status' => 'draft', 'sort' => 500,
            'country_id' => app(\App\Support\AdminScope::class)->selected()?->id,
            'criteria' => [['key' => '', 'label' => '', 'weight' => 1, 'hint' => '']]]), 'countries' => $this->countries()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rating = new AuthorRating;
        $this->fill($rating, $request);

        return redirect()->route('admin.author-ratings.scores', $rating)->with('status', 'Рейтинг создан — ставьте оценки');
    }

    public function edit(AuthorRating $rating): View
    {
        return view('admin.author-ratings.edit', ['rating' => $rating, 'countries' => $this->countries()]);
    }

    public function update(Request $request, AuthorRating $rating): RedirectResponse
    {
        $this->fill($rating, $request);

        return redirect()->route('admin.author-ratings.edit', $rating)->with('status', 'Настройки сохранены');
    }

    public function destroy(AuthorRating $rating): RedirectResponse
    {
        $rating->delete();

        return redirect()->route('admin.author-ratings.index')->with('status', "Рейтинг «{$rating->title}» удалён");
    }

    public function scores(AuthorRating $rating): View
    {
        $rows = $rating->ranked(publicOnly: false)->map(fn ($e) => [
            'key' => $e->rateable_type.':'.$e->rateable->slug,
            'title' => AuthorSubjects::name($e->rateable),
            'sub' => AuthorSubjects::bankOf($e->rateable)?->displayName(),
            'hidden' => ! AuthorSubjects::isVisible($e->rateable),
            'scores' => (object) ($e->scores ?? []),
            'verdict' => (string) $e->verdict,
            'pros' => implode("\n", $e->pros ?? []), 'cons' => implode("\n", $e->cons ?? []),
            'updated' => $e->updated_at?->format('d.m.Y'),
        ])->values();

        return view('admin.author-ratings.scores', ['rating' => $rating, 'rows' => $rows, 'criteria' => $rating->criteriaList()]);
    }

    /** Сохранить таблицу целиком: строки формы — оценки, строки, которых нет в форме, удаляются. */
    public function saveScores(Request $request, AuthorRating $rating): RedirectResponse
    {
        $data = $request->validate([
            'rows' => ['nullable', 'array', 'max:500'],
            'rows.*.key' => ['required', 'string', 'max:200', 'regex:/^[a-z_]+:[A-Za-z0-9_-]+$/'],
            'rows.*.scores' => ['nullable', 'array'],
            'rows.*.scores.*' => ['nullable', 'numeric', 'min:0', 'max:'.$rating->scale],
            'rows.*.verdict' => ['nullable', 'string', 'max:2000'],
            'rows.*.pros' => ['nullable', 'string', 'max:2000'],
            'rows.*.cons' => ['nullable', 'string', 'max:2000'],
        ]);
        $keys = array_column($rating->criteriaList(), 'key');
        $lines = fn (?string $t) => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $t))));
        $kept = [];
        $missing = 0;

        DB::transaction(function () use ($data, $rating, $keys, $lines, &$kept, &$missing) {
            foreach ($data['rows'] ?? [] as $row) {
                [$type, $slug] = explode(':', $row['key'], 2);
                $model = $type === $rating->subject ? AuthorSubjects::find($type, $slug) : null;
                if (! $model) {
                    $missing++;

                    continue;
                }
                $scores = [];
                foreach ($keys as $k) {
                    $v = $row['scores'][$k] ?? null;
                    if ($v !== null && $v !== '') {
                        $scores[$k] = round((float) $v, 1);
                    }
                }
                $entry = $rating->entries()->updateOrCreate(
                    ['rateable_type' => $type, 'rateable_id' => $model->getKey()],
                    ['scores' => $scores, 'total' => $rating->score($scores), 'verdict' => trim((string) ($row['verdict'] ?? '')) ?: null,
                        'pros' => $lines($row['pros'] ?? null), 'cons' => $lines($row['cons'] ?? null)],
                );
                $kept[] = $entry->id;
            }
            $rating->entries()->whereNotIn('id', $kept ?: [0])->delete();
        });

        return redirect()->route('admin.author-ratings.scores', $rating)
            ->with('status', 'Оценки сохранены: '.count($kept).($missing ? ", не найдено: {$missing}" : ''));
    }

    private function fill(AuthorRating $rating, Request $request): void
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'alpha_dash', 'max:120', Rule::unique('author_ratings')->ignore($rating->id)],
            'subject' => ['required', Rule::in(array_keys(AuthorSubjects::all()))],
            'country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'scale' => ['required', Rule::in(array_keys(AuthorRating::SCALES))],
            'lead' => ['nullable', 'string', 'max:1000'],
            'method' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(array_keys(AuthorRating::STATUSES))],
            'is_featured' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'criteria' => ['required', 'array', 'min:1', 'max:20'],
            'criteria.*.label' => ['nullable', 'string', 'max:80'],
            'criteria.*.key' => ['nullable', 'string', 'max:40'],
            'criteria.*.weight' => ['nullable', 'integer', 'min:1', 'max:10'],
            'criteria.*.hint' => ['nullable', 'string', 'max:200'],
        ], ['criteria.required' => 'Нужен хотя бы один критерий']);

        // Ключ критерия — из подписи; он связывает баллы, поэтому при переименовании прежний ключ сохраняется
        $criteria = [];
        foreach ($data['criteria'] as $c) {
            $label = trim((string) ($c['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $key = trim((string) ($c['key'] ?? '')) ?: (slug($label, '_') ?: 'c'.(count($criteria) + 1));
            while (collect($criteria)->contains('key', $key)) {
                $key .= '_2';
            }
            $criteria[] = ['key' => $key, 'label' => $label, 'weight' => (int) ($c['weight'] ?? 1) ?: 1, 'hint' => trim((string) ($c['hint'] ?? '')) ?: null];
        }
        abort_if(! $criteria, back()->withErrors(['criteria' => 'Нужен хотя бы один критерий'])->withInput());
        if ($rating->exists && $rating->entries()->exists() && $data['subject'] !== $rating->subject) {
            abort(back()->withErrors(['subject' => 'В рейтинге уже есть оценки — вид предмета не меняется'])->withInput());
        }

        $rating->fill([
            'title' => $data['title'], 'slug' => ($data['slug'] ?? null) ?: $rating->slug, // пустой адрес у существующего — не меняется 'subject' => $data['subject'], 'country_id' => $data['country_id'] ?? null,
            'scale' => (int) $data['scale'], 'lead' => $data['lead'] ?? null, 'method' => $data['method'] ?? null, 'status' => $data['status'],
            'is_featured' => $request->boolean('is_featured'), 'sort' => $data['sort'] ?? 500, 'criteria' => $criteria,
        ]);
        if ($data['status'] === 'draft') {
            $rating->published_at = null;
        }
        $rating->save();

        // Критерии или шкала поменялись — пересчитать итоги
        foreach ($rating->entries as $e) {
            $e->update(['total' => $rating->score($e->scores ?? [])]);
        }
    }

    private function countries()
    {
        return app(\App\Support\AdminScope::class)->countryQuery()->get();
    }
}
