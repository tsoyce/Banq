<?php

namespace App\Support;

use App\Http\Middleware\GuestPageCache;
use App\Models\Loan;
use App\Models\Perk;
use App\Models\Review;
use App\Models\ServicePackage;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * A606 · Есть ли в разделе хоть что-то для выбранной страны. Пустой раздел не показывается в меню, подвале, на главной,
 * в сравнении и карте сайта; первая же запись возвращает его сама. Сам адрес раздела работает всегда.
 *
 * Ответ лежит в кеше вместе с версией GuestPageCache: любая правка в админке меняет версию, и он считается заново.
 * Версия — внутри записи, а не в ключе: иначе файлы кеша копятся (A584).
 */
class SectionFill
{
    /** Разделы, которые прячутся пустыми. Остальные видны всегда. */
    public const SECTIONS = ['packages', 'loans', 'perks', 'reviews'];

    private const TTL = 600;

    /** @var array<int, array<string, bool>> страна => [раздел => есть записи] */
    private array $memo = [];

    public function __construct(private CurrentCountry $country) {}

    /** Раздел показывать? Неизвестный раздел и сайт до установки — да. */
    public function has(string $section, ?int $countryId = null): bool
    {
        return ! in_array($section, self::SECTIONS, true) || $this->map($countryId ?? $this->country->id())[$section];
    }

    /** @return array<string, bool> */
    private function map(?int $id): array
    {
        if ($id === null || ! Installation::isInstalled()) {
            return array_fill_keys(self::SECTIONS, true);
        }

        return $this->memo[$id] ??= $this->cached($id);
    }

    /** @return array<string, bool> */
    private function cached(int $id): array
    {
        try {
            $version = (int) Cache::get(GuestPageCache::VERSION, 1);
            $hit = Cache::get('section_fill.'.$id);
            if (is_array($hit) && ($hit['version'] ?? null) === $version) {
                return $hit['map'];
            }
            $map = [
                'packages' => ServicePackage::query()->active()->inCountry($id)->exists(),
                'loans' => Loan::query()->active()->inCountry($id)->exists(),
                'perks' => Perk::query()->active()->forCountry($id)->exists(),
                'reviews' => Review::query()->approved()->inCountry($id)->exists(),
            ];
            Cache::put('section_fill.'.$id, ['version' => $version, 'map' => $map], self::TTL);

            return $map;
        } catch (Throwable) {
            return array_fill_keys(self::SECTIONS, true); // таблиц ещё нет (до миграций)
        }
    }
}
