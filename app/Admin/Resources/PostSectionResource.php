<?php

namespace App\Admin\Resources;

use App\Admin\Resource;
use App\Models\Post;
use App\Models\PostSection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A136 · Разделы журнала — первый уровень над рубриками: Новости, Обзоры, Аналитика, Гайды, Мнения, Технологии, Личное.
 * Адрес /blog/{slug}; slug не может совпадать с адресом публикации (иначе публикация станет недоступна).
 */
class PostSectionResource extends Resource
{
    public const ICONS = ['news', 'star', 'chart', 'bulb', 'quote', 'wifi', 'heart', 'trend', 'info', 'award', 'globe', 'bank', 'card', 'piggy', 'coins', 'shield', 'spark', 'layers', 'user', 'code', 'camera', 'gift'];

    public function key(): string
    {
        return 'post-sections';
    }

    public function label(): string
    {
        return 'Разделы журнала';
    }

    public function singular(): string
    {
        return 'раздел';
    }

    public function model(): string
    {
        return PostSection::class;
    }

    public function icon(): string
    {
        return 'grid';
    }

    public function exchangeEntity(): ?string
    {
        return 'post_sections';
    }

    public function query(): Builder
    {
        return PostSection::query()->withCount(['posts', 'categories']);
    }

    public function defaultSort(): array
    {
        return ['sort', 'asc'];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Раздел', 'sort' => 'name', 'render' => fn (PostSection $s) => self::html('<span class="flex items-center gap-2"><span class="w-3 h-3 rounded-full" style="background:'.e($s->colorOrDefault()).'"></span><b>'.e($s->name).'</b></span><span class="faint text-xs line-clamp-1">'.e($s->tagline).'</span>')],
            ['key' => 'slug', 'label' => 'Адрес', 'sort' => 'slug', 'render' => fn (PostSection $s) => self::html('<span class="mono text-xs">/blog/'.e($s->slug).'</span>')],
            ['key' => 'posts', 'label' => 'Публикаций', 'sort' => 'posts_count', 'render' => fn (PostSection $s) => self::html('<span class="tabular">'.$s->posts_count.'</span>')],
            ['key' => 'categories', 'label' => 'Рубрик', 'sort' => 'categories_count', 'render' => fn (PostSection $s) => self::html('<span class="tabular">'.$s->categories_count.'</span>')],
            ['key' => 'sort', 'label' => 'Порядок', 'sort' => 'sort'],
            ['key' => 'in_nav', 'label' => 'В меню', 'sort' => 'in_nav', 'render' => fn (PostSection $s) => self::yesNo($s->in_nav)],
            ['key' => 'is_active', 'label' => 'На сайте', 'sort' => 'is_active', 'render' => fn (PostSection $s) => self::yesNo($s->is_active)],
        ];
    }

    public function fields(?Model $model = null): array
    {
        return [
            ['name' => 'name', 'label' => 'Название', 'rules' => ['required', 'string', 'max:80']],
            ['name' => 'slug', 'slug_from' => ['name'], 'label' => 'Адрес', 'help' => '/blog/{адрес}; пусто — из названия', 'rules' => ['nullable', 'alpha_dash', 'max:60', Rule::unique('post_sections')->ignore($model),
                // адрес публикации занят — раздел перекрыл бы её
                fn ($attr, $v, $fail) => $v && Post::withoutGlobalScopes()->where('type', 'post')->where('slug', $v)->exists() ? $fail('Этот адрес уже занят публикацией.') : null,
                Rule::notIn(['rss.xml', 'c', 'tag', 'comments'])]],
            ['name' => 'tagline', 'label' => 'Подзаголовок', 'span' => 2, 'help' => 'одна фраза в шапке раздела и в плитке на главной', 'rules' => ['nullable', 'string', 'max:255']],
            ['name' => 'description', 'label' => 'Описание (SEO)', 'type' => 'textarea', 'span' => 2, 'rules' => ['nullable', 'string', 'max:1000']],
            ['name' => 'color', 'label' => 'Цвет', 'type' => 'color', 'rules' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/']],
            ['name' => 'icon', 'label' => 'Иконка', 'type' => 'select', 'options' => array_combine(self::ICONS, self::ICONS)],
            ['name' => 'kind', 'label' => 'Формат новых публикаций', 'type' => 'select', 'options' => ['' => '—'] + Post::KINDS, 'rules' => ['nullable', Rule::in(array_keys(Post::KINDS))], 'help' => 'подставляется в редакторе при выборе раздела'],
            ['name' => 'sort', 'label' => 'Порядок', 'type' => 'number', 'rules' => ['nullable', 'integer', 'min:0', 'max:65000'], 'default' => 500],
            ['name' => 'market_news', 'label' => 'Показывать новости рынка', 'type' => 'bool', 'help' => 'заголовки из источников (Контент → Новости рынка) справа в разделе'],
            ['name' => 'in_nav', 'label' => 'Подпункт «Журнала» в меню', 'type' => 'bool', 'default' => true],
            ['name' => 'is_active', 'label' => 'Показывать на сайте', 'type' => 'bool', 'default' => true],
        ];
    }

    public function saving(Model $m, array $data, Request $request): void
    {
        $m->sort ??= 500;
        $m->kind = $m->kind ?: null;
        $m->slug = $m->slug ?: (Str::slug($m->name, '-', 'ru') ?: 'section-'.Str::random(4));
    }

    public function publicUrl(Model $m): ?string
    {
        return $m->is_active ? $m->url() : null;
    }

    public function summary(): array
    {
        return ['Разделов' => PostSection::count(), 'Публикаций без раздела' => Post::query()->where('type', 'post')->whereNull('section_id')->count()];
    }
}
