<?php

namespace App\Services\Exchange\Entities;

use App\Models\PostSection;
use App\Services\Exchange\Entity;
use App\Services\Exchange\ImportContext;
use App\Services\Exchange\RowError;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A136 · Разделы журнала (Новости, Обзоры, Аналитика…): ключ — slug (или name). */
class PostSectionEntity extends Entity
{
    public function key(): string
    {
        return 'post_sections';
    }

    public function label(): string
    {
        return 'Разделы журнала';
    }

    public function description(): string
    {
        return 'Первый уровень журнала над рубриками: Новости, Обзоры, Аналитика, Гайды… Адрес /blog/{slug}. Ключ — slug; если его нет — name.';
    }

    public function aliases(): array
    {
        return ['sections', 'разделы', 'разделы журнала'];
    }

    public function fields(): array
    {
        return [
            'slug' => ['string', 'example' => 'reviews', 'rules' => 'max:60|alpha_dash'],
            'name' => ['string', 'example' => 'Обзоры', 'rules' => 'max:80', 'aliases' => ['название', 'раздел']],
            'tagline' => ['string', 'rules' => 'max:255', 'aliases' => ['подзаголовок']],
            'description' => ['text', 'aliases' => ['описание']],
            'color' => ['string', 'rules' => 'regex:/^#[0-9a-fA-F]{6}$/'],
            'icon' => ['string', 'rules' => 'max:30'],
            'kind' => ['string', 'rules' => 'max:20', 'desc' => 'формат новых публикаций: news, review, guide, analytics, article'],
            'market_news' => ['bool', 'desc' => 'показывать новости рынка в разделе'],
            'in_nav' => ['bool', 'desc' => 'подпункт «Журнала» в меню'],
            'is_active' => ['bool'],
            'sort' => ['int'],
        ];
    }

    public function find(array $row, ImportContext $ctx): ?Model
    {
        return isset($row['slug']) ? PostSection::query()->where('slug', $row['slug'])->first()
            : (isset($row['name']) ? PostSection::query()->where('name', $row['name'])->first() : throw new RowError('нужен slug или name'));
    }

    public function attributes(array $row, ImportContext $ctx, ?Model $existing): array
    {
        if (! $existing) {
            $row['name'] ?? throw new RowError('для нового раздела нужен name');
            $row['slug'] ??= Str::slug($row['name'], '-', 'ru');
        }

        return $row;
    }

    public function newModel(): Model
    {
        return new PostSection;
    }

    public function rowLabel(array $row): string
    {
        return $row['slug'] ?? $row['name'] ?? '?';
    }

    public function exportQuery(array $filters): Builder
    {
        return PostSection::query()->ordered();
    }

    public function toRow(Model $m): array
    {
        return $this->exportFields($m);
    }
}
