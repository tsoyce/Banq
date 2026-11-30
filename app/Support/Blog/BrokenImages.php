<?php

namespace App\Support\Blog;

use App\Models\Post;
use App\Services\WordPress\WpImporter;
use App\Services\WordPress\WpMedia;

/**
 * A253 · Картинки в текстах публикаций и страниц, которые лежат на чужих сайтах (OneDrive, Дзен, ВКонтакте…).
 * Такие картинки пропадают вместе с чужим сайтом. Страница админки «Недостающие картинки» показывает их по статьям
 * и ставит на место ссылки свой файл: загруженный вручную или скачанный сервером. Меняется только адрес картинки,
 * остальной текст не трогается.
 */
class BrokenImages
{
    public function __construct(private WpMedia $media) {}

    /**
     * Все чужие картинки по статьям; сначала те, что не скачались при переносе с WordPress.
     *
     * @return list<array{post: Post, images: list<array{src: string, open: ?string, failed: bool}>}>
     */
    public function list(): array
    {
        $failed = $this->failedOnImport();
        $own = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $out = [];
        Post::withoutGlobalScopes()->whereIn('type', ['post', 'page'])->where('body', 'like', '%<img%')
            ->orderByDesc('published_at')->get(['id', 'type', 'title', 'slug', 'body', 'status', 'published_at'])
            ->each(function (Post $p) use (&$out, $failed, $own) {
                $images = [];
                foreach (self::sources((string) $p->body) as $src) {
                    $host = strtolower((string) parse_url($src, PHP_URL_HOST));
                    if (! preg_match('#^https?://#i', $src) || $host === '' || $host === $own) {
                        continue;
                    }
                    $images[$src] = ['src' => $src, 'open' => self::openUrl($src), 'failed' => isset($failed[$src])];
                }
                if ($images) {
                    $out[] = ['post' => $p, 'images' => collect($images)->sortByDesc('failed')->values()->all()];
                }
            });

        return collect($out)->sortByDesc(fn ($r) => collect($r['images'])->where('failed', true)->count())->values()->all();
    }

    /** Адреса картинок в HTML (как в тексте, сущности раскрыты). */
    public static function sources(string $html): array
    {
        preg_match_all('#<img\b[^>]*?\ssrc=(["\'])(.*?)\1#is', $html, $m);

        return array_values(array_unique(array_map(fn ($s) => html_entity_decode($s, ENT_QUOTES | ENT_HTML5), $m[2])));
    }

    /** Где посмотреть оригинал человеку: у старых ссылок OneDrive API — обычная ссылка 1drv.ms (открывается в браузере). */
    public static function openUrl(string $src): ?string
    {
        if (preg_match('#^https://api\.onedrive\.com/v1\.0/shares/(s![A-Za-z0-9_-]+)/#', $src, $m)) {
            return 'https://1drv.ms/i/'.$m[1];
        }
        if (preg_match('#\.files\.1drv\.com/#', $src)) {
            return null; // временная ссылка на скачивание, давно не работает
        }

        return $src;
    }

    /** Поставить свой файл вместо картинки $src в тексте. Возвращает, сколько мест заменено. */
    public function replace(Post $post, string $src, string $path): int
    {
        $body = (string) $post->body;
        $n = 0;
        foreach (array_unique([$src, htmlspecialchars($src, ENT_QUOTES | ENT_HTML5), str_replace('&', '&amp;', $src)]) as $variant) {
            $body = preg_replace_callback('#(<img\b[^>]*?\ssrc=)(["\'])'.preg_quote($variant, '#').'\2#is', function ($m) use ($path, &$n) {
                $n++;

                return $m[1].$m[2].$path.$m[2];
            }, $body);
        }
        if ($n) {
            $post->timestamps = false;
            $post->forceFill(['body' => $body])->saveQuietly();
        }

        return $n;
    }

    /** Загруженный файл → проверка и перекодирование как при переносе (WpMedia: сигнатура, код внутри, без EXIF, ≤ 2400px). */
    public function store(string $bytes, string $originalName): array
    {
        $r = $this->media->store($bytes, 'manual/'.date('Y/m').'/'.pathinfo($originalName, PATHINFO_FILENAME).'-'.bin2hex(random_bytes(3)).'.'.(pathinfo($originalName, PATHINFO_EXTENSION) ?: 'jpg'));

        return $r['ok'] && ($r['kind'] ?? null) !== 'image' ? ['ok' => false, 'reason' => 'это не картинка'] : $r;
    }

    /** Попробовать скачать сервером ещё раз. */
    public function fetch(string $src): array
    {
        return $this->media->fetch($src, $src);
    }

    /** Адреса, которые не скачались при переносе с WordPress (по отчёту переноса, если он есть). */
    private function failedOnImport(): array
    {
        try {
            $state = app(WpImporter::class)->state();
        } catch (\Throwable) {
            return [];
        }

        return collect($state['results'] ?? [])->flatMap(fn ($r) => $r['missing'] ?? [])
            ->map(fn ($u) => html_entity_decode((string) $u, ENT_QUOTES | ENT_HTML5))->flip()->all();
    }
}
