<?php

namespace App\Support;

use App\Admin\Resource;
use App\Services\Crawl\Fetcher;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * A244 · Картинка по ссылке с чужого сайта → свой файл в public/uploads/{папка}.
 * Чужие сайты запрещают встраивание (hotlink), меняют адреса и отдают WebP через CDN — на своём сервере картинка не пропадёт.
 * Внутренние адреса не скачиваются (защита от SSRF), SVG — только без скриптов, до 3 МБ.
 */
class RemoteImage
{
    public const MAX = 3_000_000;

    /** Ссылка ведёт на другой сайт (не наш и не относительный путь). */
    public static function isExternal(?string $url, ?string $ownHost = null): bool
    {
        if (! $url || ! preg_match('~^https?://~i', $url)) {
            return false;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $host !== '' && $host !== strtolower((string) ($ownHost ?? request()->getHost()));
    }

    /** Скачать и сохранить; путь вида /uploads/banks/halyk-ab12cd.png или null, если не вышло. */
    public static function store(string $url, string $dir, string $name): ?string
    {
        try {
            [$body, $ext] = self::fetch($url) ?? [null, null];
            if ($body === null) {
                return null;
            }
            $dir = trim($dir, '/');
            if (! is_dir(public_path($dir))) {
                mkdir(public_path($dir), 0775, true);
            }
            $file = (Str::limit(slug($name), 40, '') ?: 'image').'-'.Str::lower(Str::random(6)).'.'.$ext;
            file_put_contents(public_path($dir.'/'.$file), $body);

            return '/'.$dir.'/'.$file;
        } catch (Throwable) {
            return null;
        }
    }

    /** Скачать и проверить, не сохраняя: [содержимое, расширение] или null. Переадресация во внутреннюю сеть тоже запрещена. */
    public static function fetch(string $url): ?array
    {
        $guard = app(Fetcher::class);
        $guard->guardUrl($url);
        $res = Http::timeout(15)->withUserAgent((string) config('banq.crawl.user_agent'))
            ->withOptions(['allow_redirects' => ['max' => 5, 'on_redirect' => fn ($req, $r, $uri) => $guard->guardUrl((string) $uri)]])
            ->withHeaders(['Accept' => 'image/avif,image/webp,image/png,image/svg+xml,image/*;q=0.8', 'Referer' => self::origin($url)])->get($url);
        $body = $res->body();
        if ($res->failed() || $body === '' || strlen($body) > self::MAX) {
            return null;
        }
        $ext = self::ext(strtolower((string) strtok((string) $res->header('Content-Type'), ';')), $body);

        return ! $ext || ($ext === 'svg' && ! Resource::safeSvg($body)) ? null : [$body, $ext];
    }

    /** Тип по заголовку или по первым байтам (CDN часто отдаёт application/octet-stream). */
    public static function ext(string $type, string $body): ?string
    {
        $head = ltrim(substr($body, 0, 256));

        return match (true) {
            str_contains($type, 'svg') || str_starts_with($head, '<svg') || (str_starts_with($head, '<?xml') && str_contains(substr($body, 0, 2048), '<svg')) => 'svg',
            str_starts_with($body, "\x89PNG") || str_contains($type, 'png') => 'png',
            (str_starts_with($body, 'RIFF') && substr($body, 8, 4) === 'WEBP') || str_contains($type, 'webp') => 'webp',
            str_starts_with($body, "\xFF\xD8") || str_contains($type, 'jpeg') => 'jpg',
            str_starts_with($body, 'GIF8') || str_contains($type, 'gif') => 'gif',
            substr($body, 4, 8) === 'ftypavif' || str_contains($type, 'avif') => 'avif',
            str_starts_with($body, "\x00\x00\x01\x00") || str_contains($type, 'icon') => 'ico',
            default => null,
        };
    }

    private static function origin(string $url): string
    {
        $p = parse_url($url);

        return ($p['scheme'] ?? 'https').'://'.($p['host'] ?? '').'/';
    }
}
