<?php

namespace App\Support\Blog;

use App\Models\Post;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * A285 · Превью видео YouTube со своего сервера. Картинку скачивает сервер (при сохранении статьи и по расписанию),
 * посетитель получает её с нашего домена — без единого запроса к YouTube до нажатия (A217: без VPN в РФ/КЗ YouTube висит).
 * Не скачалось — заглушка остаётся градиентной.
 */
class YoutubeThumbs
{
    public const DIR = 'uploads/yt';

    public static function valid(string $id): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id);
    }

    public static function path(string $id): string
    {
        return public_path(self::DIR.'/'.$id.'.jpg');
    }

    /** Адрес своей копии или null, если её ещё нет. */
    public static function url(string $id): ?string
    {
        return self::valid($id) && is_file(self::path($id)) ? '/'.self::DIR.'/'.$id.'.jpg' : null;
    }

    /** id всех видео YouTube в тексте статьи. */
    public static function ids(string $html): array
    {
        preg_match_all('/<div\s[^>]*data-embed="youtube"[^>]*>/', $html, $tags);
        $ids = [];
        foreach ($tags[0] as $tag) {
            if (preg_match('/data-slug="([A-Za-z0-9_-]{6,20})"/', $tag, $m)) {
                $ids[] = $m[1];
            }
        }

        return array_values(array_unique($ids));
    }

    /** Скачать недостающие превью статьи; вернёт, сколько скачано. Ошибки сети не мешают сохранению статьи. */
    public static function fetchFor(Post $post, int $timeout = 5): int
    {
        $n = 0;
        foreach (self::ids((string) $post->body) as $id) {
            $n += (int) self::fetch($id, $timeout);
        }

        return $n;
    }

    public static function fetch(string $id, int $timeout = 5): bool
    {
        if (! self::valid($id) || is_file(self::path($id))) {
            return false;
        }
        // maxresdefault есть не у всех видео; hqdefault (480×360) — у всех
        foreach (['maxresdefault', 'sddefault', 'hqdefault'] as $size) {
            try {
                $r = Http::timeout($timeout)->connectTimeout(3)->get("https://i.ytimg.com/vi/{$id}/{$size}.jpg");
            } catch (Throwable) {
                return false; // сеть недоступна — нет смысла пробовать другие размеры
            }
            $body = $r->body();
            // заглушка «нет картинки» у YouTube — 120×90 и ~1 КБ; берём только настоящий JPEG
            if ($r->successful() && str_starts_with($body, "\xFF\xD8\xFF") && strlen($body) > 3000) {
                @mkdir(dirname(self::path($id)), 0755, true);
                $tmp = self::path($id).'.part';

                return file_put_contents($tmp, $body) !== false && rename($tmp, self::path($id));
            }
        }

        return false;
    }
}
