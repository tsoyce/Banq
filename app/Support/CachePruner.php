<?php

namespace App\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A584 · Удаление просроченных файлов файлового кеша (banq:cache-prune, раз в час). Первые 10 символов файла — время
 * окончания (Illuminate\Cache\FileStore). Живые и бессрочные записи не трогаем; чужие файлы в папке — тоже.
 */
final class CachePruner
{
    /** @return array{removed: int, freed: int, kept: int, size: int} */
    public function prune(?string $dir = null): array
    {
        $dir ??= (string) config('cache.stores.file.path');
        $r = ['removed' => 0, 'freed' => 0, 'kept' => 0, 'size' => 0];
        if (! is_dir($dir)) {
            return $r;
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! $file->isFile() || ! preg_match('/^[0-9a-f]{40}$/', $file->getFilename())) {
                continue;
            }
            $path = $file->getPathname();
            $size = (int) @filesize($path);
            $expires = (string) @file_get_contents($path, false, null, 0, 10);
            // минута запаса: запись, истёкшую только что, может в этот миг перезаписывать посетитель
            if (preg_match('/^\d{10}$/', $expires) && (int) $expires < now()->getTimestamp() - 60 && @unlink($path)) {
                $r['removed']++;
                $r['freed'] += $size;
            } else {
                $r['kept']++;
                $r['size'] += $size;
            }
        }

        return $r;
    }
}
