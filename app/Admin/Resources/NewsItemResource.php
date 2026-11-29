<?php

namespace App\Admin\Resources;

use App\Admin\Resource;
use App\Models\Bank;
use App\Models\NewsItem;
use App\Models\NewsSource;
use App\Models\PaymentSystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A101 · Новости рынка: модерация (на сайт / отклонить / закрепить), правка заголовка и анонса, связи с банками и МПС. */
class NewsItemResource extends Resource
{
    public function key(): string
    {
        return 'news';
    }

    public function label(): string
    {
        return 'Новости рынка';
    }

    public function singular(): string
    {
        return 'новость';
    }

    public function model(): string
    {
        return NewsItem::class;
    }

    public function icon(): string
    {
        return 'trend';
    }

    public function description(): ?string
    {
        return 'Бесспорное по теме публикуется само, здесь ждёт только спорное — с причиной. «В журнал» — черновик публикации.'; // A232
    }

    public function canCreate(): bool
    {
        return false;
    }

    public function query(): Builder
    {
        return NewsItem::query()->with(['source', 'country', 'banks']);
    }

    public function countryScope(): ?string
    {
        return 'country_id';
    }

    public function countryNullable(): bool
    {
        return true;
    }

    public function search(): array
    {
        return ['title', 'summary', 'url'];
    }

    public function defaultSort(): array
    {
        return ['published_at', 'desc'];
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Статус', 'options' => NewsItem::STATUSES, 'apply' => fn ($q, $v) => $q->where('status', $v)],
            // A232 · почему на проверке
            'flag' => ['label' => 'Спорность', 'options' => ['any' => 'Любая спорность'] + \App\Services\News\NewsTriage::FLAGS,
                'apply' => fn ($q, $v) => $v === 'any' ? $q->whereNotNull('flags') : $q->where('flags', 'like', '%"'.$v.'"%')],
            'source' => ['label' => 'Источник', 'options' => fn () => NewsSource::query()->orderBy('name')->pluck('name', 'id')->all(), 'apply' => fn ($q, $v) => $q->where('news_source_id', (int) $v)],
            'bank' => ['label' => 'Банк', 'options' => fn () => Bank::query()->whereExists(fn ($e) => $e->from('news_item_links')->whereColumn('linkable_id', 'banks.id')->where('linkable_type', 'bank'))->orderBy('name')->get()->mapWithKeys(fn ($b) => [$b->id => $b->displayName()])->all(),
                'apply' => fn ($q, $v) => $q->whereExists(fn ($e) => $e->from('news_item_links')->whereColumn('news_item_id', 'news_items.id')->where('linkable_type', 'bank')->where('linkable_id', (int) $v))],
        ];
    }

    public function columns(): array
    {
        $st = ['pending' => 'pending', 'published' => 'approved', 'rejected' => 'rejected'];

        return [
            ['key' => 'title', 'label' => 'Новость', 'sort' => 'title', 'render' => fn (NewsItem $n) => self::html(
                '<a href="'.e($n->url).'" target="_blank" rel="noopener nofollow" class="font-semibold hover:underline underline-offset-4 block max-w-[38rem]">'.($n->is_pinned ? '📌 ' : '').e($n->title).'</a>'
                .($n->summary ? '<span class="block muted text-xs max-w-[38rem]">'.e(Str::limit($n->summary, 150)).'</span>' : '')
                .'<span class="faint text-xs">'.e($n->sourceName()).($n->banks->isNotEmpty() ? ' · '.e($n->banks->map->displayName()->implode(', ')) : '').($n->post_id ? ' · в журнале' : '').'</span>'
                .collect($n->flagLabels())->map(fn ($l) => ' <span class="chip !py-0 !text-[11px] status-pending">'.e($l).'</span>')->implode(''))], // A232
            ['key' => 'status', 'label' => 'Статус', 'sort' => 'status', 'render' => fn (NewsItem $n) => self::html('<span class="chip status-'.($st[$n->status] ?? 'pending').'"><span class="status-dot"></span>'.e(NewsItem::STATUSES[$n->status] ?? $n->status).'</span>')],
            ['key' => 'published_at', 'label' => 'Когда', 'sort' => 'published_at', 'render' => fn (NewsItem $n) => self::html('<span class="text-sm whitespace-nowrap">'.e($n->published_at?->diffForHumans() ?? '—').'</span>')],
            ['key' => 'clicks', 'label' => 'Переходов', 'sort' => 'clicks', 'class' => 'tabular'],
        ];
    }

    public function fields(?Model $model = null): array
    {
        return [
            ['name' => 'title', 'label' => 'Заголовок', 'span' => 2, 'rules' => ['required', 'string', 'max:300']],
            ['name' => 'summary', 'label' => 'Анонс', 'type' => 'textarea', 'span' => 2, 'help' => 'коротко, своими словами или из ленты; полный текст не копируем', 'rules' => ['nullable', 'string', 'max:600']],
            ['name' => 'status', 'label' => 'Статус', 'type' => 'select', 'options' => NewsItem::STATUSES, 'rules' => ['required', 'in:pending,published,rejected']],
            ['name' => 'is_pinned', 'label' => 'Закрепить сверху', 'type' => 'bool'],
            ['name' => 'image_url', 'label' => 'Картинка (адрес)', 'type' => 'url', 'span' => 2, 'rules' => ['nullable', 'url:http,https', 'max:1000']],
            ['name' => 'bank_ids', 'label' => 'Банки', 'type' => 'checks', 'virtual' => true, 'span' => 2,
                'options' => fn () => Bank::query()->when($model?->country_id, fn ($q, $c) => $q->where('country_id', $c))->orderBy('name')->get()->mapWithKeys(fn ($b) => [$b->id => $b->displayName()])->all(),
                'value' => fn (?Model $m) => $m ? DB::table('news_item_links')->where('news_item_id', $m->id)->where('linkable_type', 'bank')->pluck('linkable_id')->all() : [], 'rules' => ['nullable', 'array']],
            ['name' => 'system_ids', 'label' => 'Платёжные системы', 'type' => 'checks', 'virtual' => true, 'span' => 2,
                'options' => fn () => PaymentSystem::query()->ordered()->get()->mapWithKeys(fn ($p) => [$p->id => $p->displayName()])->all(),
                'value' => fn (?Model $m) => $m ? DB::table('news_item_links')->where('news_item_id', $m->id)->where('linkable_type', 'payment_system')->pluck('linkable_id')->all() : [], 'rules' => ['nullable', 'array']],
        ];
    }

    public function saving(Model $m, array $data, Request $request): void
    {
        if ($m->isDirty('status')) {
            $m->moderated_by = auth()->id();
            $m->moderated_at = now();
        }
    }

    public function saved(Model $m, array $data, Request $request): void
    {
        foreach (['bank' => 'bank_ids', 'payment_system' => 'system_ids'] as $type => $field) {
            $ids = array_map('intval', (array) ($data[$field] ?? []));
            DB::table('news_item_links')->where('news_item_id', $m->id)->where('linkable_type', $type)->whereNotIn('linkable_id', $ids ?: [0])->delete();
            DB::table('news_item_links')->insertOrIgnore(array_map(fn ($id) => ['news_item_id' => $m->id, 'linkable_type' => $type, 'linkable_id' => $id, 'is_auto' => false], $ids));
        }
    }

    public function title(Model $m): string
    {
        return Str::limit($m->title, 80);
    }

    public function publicUrl(Model $m): ?string
    {
        return $m->url;
    }

    public function editAside(Model $m): ?string
    {
        return view('admin.news.item-aside', ['item' => $m])->render();
    }

    public function bulkActions(): array
    {
        $mod = fn (string $status) => fn (Collection $items) => $items->each->update(['status' => $status, 'moderated_by' => auth()->id(), 'moderated_at' => now()])->count();

        return [
            'publish' => ['label' => 'На сайт', 'run' => fn (Collection $m) => 'Опубликовано: '.$mod('published')($m)],
            'reject' => ['label' => 'Отклонить', 'run' => fn (Collection $m) => 'Отклонено: '.$mod('rejected')($m)],
            'pin' => ['label' => 'Закрепить', 'run' => fn (Collection $m) => 'Закреплено: '.$m->each->update(['is_pinned' => true])->count()],
            'unpin' => ['label' => 'Открепить', 'run' => fn (Collection $m) => 'Откреплено: '.$m->each->update(['is_pinned' => false])->count()],
            ...parent::bulkActions(),
        ];
    }

    /** A106 · «Собрать все сейчас» — сразу, с итогом по каждому источнику (ошибки сети видны). */
    public function headerActions(): array
    {
        return [['label' => 'Собрать все сейчас', 'url' => route('admin.news.run-all'), 'icon' => 'refill', 'post' => true]];
    }

    public function summary(): array
    {
        app(\App\Services\News\NewsCollector::class)->ensureFresh(); // A106 · без cron сбор идёт и от заходов в админку
        return ['На проверке' => NewsItem::pending()->count(), 'На сайте' => NewsItem::published()->count(), 'За сутки' => NewsItem::where('created_at', '>=', now()->subDay())->count()];
    }
}
