<?php

namespace App\Support\Media;

use App\Models\Bank;
use App\Models\Card;
use App\Models\CardTier;
use App\Models\NewsItem;
use App\Models\PaymentSystem;
use App\Models\Perk;
use App\Support\RemoteImage;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * A595 · Свои копии картинок с чужих сайтов: новости, карты, уровни карт, логотипы. Страница не ждёт чужой сервер,
 * картинка не пропадает вместе с ним, и чужой сайт не видит наших посетителей.
 *
 * Адреса в базе не меняются (обмен и сбор данных сверяют их с источником): справочник storage/app/remote-images.php
 * «адрес → свой файл» подставляет копию при выводе (local_img). Нет копии — остаётся прежний адрес.
 * Копии делает banq:images-remote; файлы — public/uploads/remote, webp до 960 точек.
 */
class RemoteCopies
{
    public const DIR = 'uploads/remote';

    private const WIDTH = 960;

    /** Старые новости почти не открывают: их копии убираем, картинка снова берётся с сайта источника. */
    private const NEWS_DAYS = 60;

    private const TRIES = 3;

    /** @var array{ok: array<string, string>, bad: array<string, array{0: int, 1: int}>}|null */
    private ?array $index = null;

    public function __construct(private ?string $public = null, private ?string $file = null)
    {
        $this->public ??= public_path();
        $this->file ??= storage_path('app/remote-images.php');
    }

    /** Адрес для страницы: своя копия, если есть. */
    public function src(?string $url): ?string
    {
        return $url ? ($this->index()['ok'][$url] ?? $url) : null;
    }

    /** @return array{added: int, failed: int, removed: int, total: int, pending: int} */
    public function run(float $budget = 40.0): array
    {
        $start = microtime(true);
        $urls = $this->urls();
        $map = $this->index();
        $added = $failed = $removed = 0;

        // Удаляем только то, что сами создали и на что больше никто не ссылается
        foreach (array_diff_key($map['ok'], $urls) as $url => $path) {
            @unlink($this->public.$path);
            unset($map['ok'][$url]);
            $removed++;
        }
        $map['bad'] = array_intersect_key($map['bad'], $urls);
        $map['ok'] = array_filter($map['ok'], fn ($path) => is_file($this->public.$path));

        // Не вышло — ещё две попытки, не чаще раза в сутки
        $todo = array_filter(array_keys(array_diff_key($urls, $map['ok'])), function ($url) use ($map) {
            [$tries, $at] = $map['bad'][$url] ?? [0, 0];

            return $tries < self::TRIES && $at < now()->subDay()->getTimestamp();
        });
        $pending = count($todo);
        foreach ($todo as $url) {
            if ($added + $failed > 0 && microtime(true) - $start > $budget) {
                break;
            }
            $pending--;
            if ($path = $this->copy($url)) {
                $map['ok'][$url] = $path;
                unset($map['bad'][$url]);
                $added++;
            } else {
                $map['bad'][$url] = [($map['bad'][$url][0] ?? 0) + 1, now()->getTimestamp()];
                $failed++;
            }
        }
        if ($map !== $this->index()) {
            $this->save($map);
        }

        return ['added' => $added, 'failed' => $failed, 'removed' => $removed, 'total' => count($map['ok']), 'pending' => $pending];
    }

    /** Чужие адреса, которые сейчас видны на сайте. @return array<string, true> */
    private function urls(): array
    {
        // A598 · Каталог — первым: он мал, а новостей за 60 дней сотни, и карты ждали бы за ними несколько часов
        $lists = [];
        foreach ([[CardTier::class, 'badge'], [Card::class, 'image'], [Bank::class, 'logo'], [PaymentSystem::class, 'logo'], [PaymentSystem::class, 'logo_alt'], [Perk::class, 'logo']] as [$model, $field]) {
            $lists[] = $model::query()->withoutGlobalScopes()->where($field, 'like', 'http%')->distinct()->pluck($field);
        }
        $lists[] = NewsItem::query()->published()->where('published_at', '>=', now()->subDays(self::NEWS_DAYS))->orderByDesc('published_at')->where('image_url', 'like', 'http%')->pluck('image_url');
        $own = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';

        return collect($lists)->flatten()->filter(fn ($u) => RemoteImage::isExternal($u, $own))->mapWithKeys(fn ($u) => [$u => true])->all();
    }

    private function copy(string $url): ?string
    {
        try {
            [$body, $ext] = RemoteImage::fetch($url) ?? [null, null];
            if ($body === null) {
                return null;
            }
            if ($ext !== 'svg') {
                $body = $this->shrink($body);
                $ext = 'webp';
            }
            if (! $body) {
                return null;
            }
            $path = '/'.self::DIR.'/'.substr(sha1($url), 0, 20).'.'.$ext;
            File::ensureDirectoryExists(dirname($this->public.$path), 0775);
            File::replace($this->public.$path, $body, 0644);

            return $path;
        } catch (Throwable) {
            return null;
        }
    }

    private function shrink(string $body): ?string
    {
        $info = @getimagesizefromstring($body);
        if (! $info || $info[0] * $info[1] > ImageVariants::MAX_PIXELS || ! ($img = @imagecreatefromstring($body))) {
            return null;
        }
        imagepalettetotruecolor($img);
        [$w, $h] = [imagesx($img), imagesy($img)];
        if ($w > self::WIDTH) {
            $small = imagecreatetruecolor(self::WIDTH, max(1, (int) round($h * self::WIDTH / $w)));
            imagealphablending($small, false);
            imagecopyresampled($small, $img, 0, 0, 0, 0, self::WIDTH, imagesy($small), $w, $h);
            $img = $small;
        }
        imagesavealpha($img, true);
        ob_start();
        $ok = imagewebp($img, null, 80);
        $out = (string) ob_get_clean();

        return $ok && $out !== '' ? $out : null;
    }

    private function index(): array
    {
        return $this->index ??= (is_file($this->file) ? (array) (include $this->file) : []) + ['ok' => [], 'bad' => []];
    }

    private function save(array $map): void
    {
        File::ensureDirectoryExists(dirname($this->file));
        File::replace($this->file, "<?php\n// A595 · создаёт banq:images-remote (App\\Support\\Media\\RemoteCopies), руками не править\nreturn ".var_export($map, true).";\n", 0644);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($this->file, true);
        }
        $this->index = $map;
    }
}
