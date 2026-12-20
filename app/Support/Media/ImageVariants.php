<?php

namespace App\Support\Media;

use GdImage;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * A564 · WebP-варианты своих картинок. Оригиналы в public/uploads и public/images не трогаются никогда; рядом,
 * в public/img/{ширина}/{тот же путь}.webp, лежат уменьшенные копии (320, 640, 960, 1440) и копия полной ширины
 * (не шире 1920); копия тяжелее оригинала не хранится. Отдаёт их .htaccess: по прежнему адресу — копию полной ширины,
 * по адресу /img/{ширина}/… — копию этой ширины; нет копии — оригинал.
 *
 * Делает их только команда banq:images (планировщик, кнопка в «Сайт → Картинки»), не веб-запрос загрузки.
 * Справочник storage/app/images.json: путь → время и размер оригинала, ширина, высота, какие копии есть и их вес.
 */
class ImageVariants
{
    public const WIDTHS = [320, 640, 960, 1440];

    public const FULL = 'full';

    public const MAX_WIDTH = 1920;

    /** Больше — не открываем: 40 Мп в GD ≈ 160 МБ памяти. */
    public const MAX_PIXELS = 40_000_000;

    public const ROOTS = ['uploads', 'images'];

    public const DIR = 'img';

    public const EXT = ['jpg', 'jpeg', 'png'];

    public function __construct(private ?string $public = null, private ?string $manifest = null)
    {
        $this->public ??= public_path();
        $this->manifest ??= storage_path('app/images.json');
    }

    /** Путь копии на диске: public/img/640/uploads/a.jpg.webp. */
    public function variantFile(string $rel, int|string $width): string
    {
        return $this->public.'/'.self::DIR.'/'.$width.'/'.$rel.'.webp';
    }

    /** @return array<string, array> */
    public function manifest(): array
    {
        if (! is_file($this->manifest)) {
            return [];
        }
        $data = json_decode((string) @file_get_contents($this->manifest), true);

        return is_array($data) ? $data : [];
    }

    private function saveManifest(array $data): void
    {
        ksort($data);
        File::ensureDirectoryExists(dirname($this->manifest));
        $tmp = $this->manifest.'.'.getmypid().'.tmp';
        file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        rename($tmp, $this->manifest);
    }

    /** Все оригиналы jpg/png: путь от public → [время, размер]. */
    public function originals(): array
    {
        $out = [];
        foreach (self::ROOTS as $root) {
            $dir = $this->public.'/'.$root;
            if (! is_dir($dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                /** @var \SplFileInfo $f */
                if ($f->isFile() && in_array(strtolower($f->getExtension()), self::EXT, true)) {
                    $rel = $root.'/'.str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
                    $out[$rel] = [$f->getMTime(), $f->getSize()];
                }
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Один проход: новые и изменённые оригиналы → копии, пропавшие оригиналы → копии удаляются.
     * Останавливается по времени ($budget секунд); остаток доделает следующий запуск.
     *
     * @return array{done:int, removed:int, pending:int, failed:array<string,string>, total:int, seconds:float}
     */
    public function run(int $quality = 80, float $budget = 50.0, ?callable $onFile = null): array
    {
        $start = microtime(true);
        $files = $this->originals();
        $map = $this->manifest();
        $done = $removed = 0;
        $failed = [];

        foreach (array_diff_key($map, $files) as $rel => $entry) {
            $this->forget($rel);
            unset($map[$rel]);
            $removed++;
        }

        $todo = array_filter($files, fn ($stat, $rel) => ! $this->fresh($map[$rel] ?? null, $stat, $quality), ARRAY_FILTER_USE_BOTH);
        $pending = count($todo);
        foreach ($todo as $rel => [$mtime, $size]) {
            if ($done > 0 && microtime(true) - $start > $budget) { // хотя бы одна за проход — очередь всегда движется
                break;
            }
            $entry = ['m' => $mtime, 's' => $size, 'q' => $quality] + $this->make($rel, $quality);
            $map[$rel] = $entry;
            $pending--;
            $done++;
            if (isset($entry['skip'])) {
                $failed[$rel] = $entry['skip'];
            }
            if ($onFile) {
                $onFile($rel, $entry);
            }
            if ($done % 25 === 0) {
                $this->saveManifest($map); // долгий первый проход не теряет сделанное, если процесс прервут
            }
        }
        if ($done || $removed) {
            $this->saveManifest($map);
        }

        return ['done' => $done, 'removed' => $removed, 'pending' => $pending, 'failed' => $failed,
            'total' => count($files), 'seconds' => round(microtime(true) - $start, 1)];
    }

    private function fresh(?array $entry, array $stat, int $quality): bool
    {
        return $entry && $entry['m'] === $stat[0] && $entry['s'] === $stat[1] && ($entry['q'] ?? 0) === $quality;
    }

    /** Копии одного оригинала. @return array{w?:int,h?:int,v?:array<string,int>,skip?:string} */
    public function make(string $rel, int $quality = 80): array
    {
        $this->forget($rel);
        $src = $this->public.'/'.$rel;
        $info = @getimagesize($src);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            return ['skip' => 'не картинка jpg/png'];
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            return ['skip' => 'больше '.(self::MAX_PIXELS / 1_000_000).' Мп'];
        }
        if (! function_exists('imagewebp')) {
            return ['skip' => 'PHP без WebP (GD)'];
        }

        try {
            $img = $this->open($src, $info[2]);
        } catch (Throwable $e) {
            return ['skip' => 'не открылся: '.mb_strimwidth($e->getMessage(), 0, 120, '…')];
        }
        if (! $img) {
            return ['skip' => 'не открылся'];
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $original = (int) filesize($src);
        $variants = [];
        $sizes = array_filter(self::WIDTHS, fn ($width) => $width < $w);
        $sizes[self::FULL] = min($w, self::MAX_WIDTH);
        foreach ($sizes as $key => $width) {
            $file = $this->variantFile($rel, $key === self::FULL ? self::FULL : $width);
            $bytes = $this->write($img, $width, $file, $quality);
            // Копия тяжелее оригинала (бывает у маленьких PNG и уже сжатых jpg) не нужна: по её адресу отдаётся оригинал.
            if ($bytes > 0 && $bytes < $original) {
                $variants[$key === self::FULL ? self::FULL : $width] = $bytes;
            } else {
                @unlink($file);
            }
        }
        imagedestroy($img);

        return ['w' => $w, 'h' => $h, 'v' => $variants];
    }

    /** Удалить все копии оригинала. */
    public function forget(string $rel): void
    {
        foreach ([...self::WIDTHS, self::FULL] as $width) {
            $f = $this->variantFile($rel, $width);
            if (is_file($f)) {
                @unlink($f);
            }
        }
    }

    /** Удалить все копии и справочник: сайт сразу отдаёт оригиналы. */
    public function purge(): void
    {
        File::deleteDirectory($this->public.'/'.self::DIR);
        @unlink($this->manifest);
    }

    /** Сводка для админки. */
    public function stats(): array
    {
        $files = $this->originals();
        $map = $this->manifest();
        $quality = (int) settings('images.quality', 80);
        $ready = $skipped = $orig = $full = $all = 0;
        $skips = [];
        foreach ($files as $rel => $stat) {
            $e = $map[$rel] ?? null;
            if (! $this->fresh($e, $stat, $quality)) {
                continue;
            }
            if (isset($e['skip'])) {
                $skipped++;
                $skips[$rel] = $e['skip'];

                continue;
            }
            $ready++;
            $orig += $stat[1];
            $full += $e['v'][self::FULL] ?? $stat[1];
            $all += array_sum($e['v'] ?? []);
        }

        return ['total' => count($files), 'ready' => $ready, 'skipped' => $skipped, 'pending' => count($files) - $ready - $skipped,
            'original_bytes' => $orig, 'full_bytes' => $full, 'variants_bytes' => $all, 'skips' => $skips];
    }

    private function open(string $src, int $type): ?GdImage
    {
        if ($type === IMAGETYPE_PNG) {
            $img = @imagecreatefrompng($src);
            if (! $img) {
                return null;
            }
            imagepalettetotruecolor($img);
            imagealphablending($img, false);
            imagesavealpha($img, true);

            return $img;
        }

        $img = @imagecreatefromjpeg($src);
        if (! $img) {
            return null;
        }
        // Фото с телефона лежат «на боку» с меткой поворота в EXIF; браузер поворачивает по ней, копия без EXIF — нет.
        $o = function_exists('exif_read_data') ? (int) ((@exif_read_data($src)['Orientation'] ?? 1)) : 1;
        $turned = match ($o) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => null,
        };
        if ($turned) {
            imagedestroy($img);
            $img = $turned;
        }

        return $img;
    }

    /** Записать копию ширины $width; вернуть её вес в байтах (0 — не вышло). */
    private function write(GdImage $img, int $width, string $file, int $quality): int
    {
        $out = $img;
        if ($width < imagesx($img)) {
            $height = max(1, (int) round(imagesy($img) * $width / imagesx($img)));
            $out = imagecreatetruecolor($width, $height);
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagecopyresampled($out, $img, 0, 0, 0, 0, $width, $height, imagesx($img), imagesy($img));
        }
        File::ensureDirectoryExists(dirname($file));
        $tmp = $file.'.tmp';
        $ok = imagewebp($out, $tmp, $quality);
        if ($out !== $img) {
            imagedestroy($out);
        }
        if (! $ok || ! is_file($tmp)) {
            @unlink($tmp);

            return 0;
        }
        rename($tmp, $file); // целиком или никак: Apache не отдаст недописанный файл

        return (int) filesize($file);
    }
}
