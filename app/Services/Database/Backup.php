<?php

namespace App\Services\Database;

use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * A588 · Ночная копия базы и загруженных картинок (banq:backup).
 *
 * Копии выкладки (deploy/banq-deploy) делаются только при выкладке и вытесняют друг друга: восемь выкладок в день —
 * два дня истории. Здесь — раз в сутки, что бы ни происходило: ежедневные за DAILY дней и воскресные за WEEKLY недель.
 * mysqldump в тюрьме cron (jailkit) недоступен, поэтому дамп пишет PHP: обычный SQL, его принимает и mysql, и
 * phpMyAdmin (docs/BACKUP.md). Каждая копия сразу перечитывается: дошла ли до конца, сошлось ли число строк.
 *
 * Картинки — папкой files/: при повторе копируются только новые и изменённые. Удалённое с сайта в копии остаётся
 * KEEP_DELETED дней. Всё лежит в storage/app/backups, с сайта не открывается.
 */
class Backup
{
    public const DAILY = 14;

    public const WEEKLY = 8;

    private const KEEP_DELETED = 60;

    private const END = '-- banq-backup-end';

    /** Таблицы, чьи строки восстанавливать незачем. */
    private const SKIP_ROWS = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches'];

    public function dir(): string
    {
        return (string) config('banq.backup.dir');
    }

    /** @return array{db: array{file: string, tables: int, rows: int}, files: array{added: int, total: int}, removed: int} */
    public function run(): array
    {
        $this->prepare();
        $db = $this->database();
        $files = $this->files();

        return ['db' => $db, 'files' => $files, 'removed' => $this->prune()];
    }

    /** Копии базы, новые сверху. @return list<array{file: string, size: int, at: int}> */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->dir().'/db-*.sql.gz') ?: [] as $path) {
            $out[] = ['file' => basename($path), 'size' => (int) filesize($path), 'at' => (int) filemtime($path)];
        }
        usort($out, fn ($a, $b) => strcmp($b['file'], $a['file']));

        return $out;
    }

    /** Путь к копии по имени; чужое имя — исключение. */
    public function path(string $file): string
    {
        $path = $this->dir().'/'.$file;
        if (! preg_match('/^db-\d{8}-\d{6}\.sql\.gz$/', $file) || ! is_file($path)) {
            throw new RuntimeException('Нет такой копии: '.$file);
        }

        return $path;
    }

    /** @return array{tables: int, rows: int} */
    public function verify(string $file): array
    {
        $in = gzopen($this->path($file), 'rb');
        $tail = '';
        while (! gzeof($in)) {
            $part = gzread($in, 1 << 20);
            if ($part === false) {
                break;
            }
            $tail = substr($tail.$part, -200);
        }
        gzclose($in);
        if (! preg_match('/^'.preg_quote(self::END, '/').' tables=(\d+) rows=(\d+)$/m', $tail, $m)) {
            throw new RuntimeException("Копия {$file} оборвана — дамп не дошёл до конца");
        }

        return ['tables' => (int) $m[1], 'rows' => (int) $m[2]];
    }

    private function prepare(): void
    {
        File::ensureDirectoryExists($this->dir(), 0700);
        @chmod($this->dir(), 0700); // в базе — почта и хеши паролей
    }

    private function database(): array
    {
        $name = 'db-'.now()->format('Ymd-His').'.sql.gz';
        $tmp = $this->dir().'/.'.$name.'.tmp';
        $out = gzopen($tmp, 'wb6') ?: throw new RuntimeException('Не записать '.$tmp);
        chmod($tmp, 0600);
        $tables = $rows = 0;
        $write = function (string $s) use ($out, $tmp): void {
            if (gzwrite($out, $s) !== strlen($s)) {
                throw new RuntimeException("Не записать {$tmp} — кончилось место на диске?");
            }
        };

        $db = DB::connection();
        $mysql = in_array($db->getDriverName(), ['mysql', 'mariadb'], true);
        if ($mysql) { // своё подключение: снимок и чтение без буфера не мешают запросам сайта
            config(['database.connections.banq_backup' => $db->getConfig()]);
            $db = DB::connection('banq_backup');
        }
        $pdo = $db->getPdo();
        try {
            if ($mysql) {
                // один снимок на все таблицы: сайт пишет, пока идёт копия
                $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            } elseif ($own = $db->transactionLevel() === 0) {
                $pdo->exec('BEGIN');
            }
            $write('-- Banq · '.now()->toIso8601String().' · '.$db->getDriverName()."\n"
                .($mysql ? "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n" : "PRAGMA foreign_keys=OFF;\nBEGIN;\n"));
            foreach ($this->schema($pdo, $mysql) as $table => $create) {
                $q = $mysql ? '`'.str_replace('`', '``', $table).'`' : '"'.str_replace('"', '""', $table).'"';
                $write("\nDROP TABLE IF EXISTS {$q};\n".implode("\n", array_map(fn ($c) => $c.';', $create))."\n");
                $tables++;
                if (! in_array($table, self::SKIP_ROWS, true)) {
                    $rows += $this->rows($pdo, $q, $mysql, $write);
                }
            }
            $write(($mysql ? "\nSET FOREIGN_KEY_CHECKS=1;\n" : "\nCOMMIT;\n").self::END." tables={$tables} rows={$rows}\n");
        } catch (\Throwable $e) {
            gzclose($out);
            @unlink($tmp);
            throw $e;
        } finally {
            if ($mysql) {
                DB::purge('banq_backup');
            } elseif ($own ?? false) {
                $pdo->exec('ROLLBACK');
            }
        }
        gzclose($out);
        rename($tmp, $this->dir().'/'.$name);
        $check = $this->verify($name);
        if ($check !== ['tables' => $tables, 'rows' => $rows]) {
            throw new RuntimeException("Копия {$name} не сошлась с базой");
        }

        return ['file' => $name] + $check;
    }

    /** @return array<string, list<string>> таблица → команды создания */
    private function schema(PDO $pdo, bool $mysql): array
    {
        $out = [];
        if ($mysql) {
            foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$t]) {
                $out[$t] = [$pdo->query('SHOW CREATE TABLE `'.str_replace('`', '``', $t).'`')->fetch(PDO::FETCH_NUM)[1]];
            }

            return $out;
        }
        foreach ($pdo->query("SELECT tbl_name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY type = 'table' DESC, name")->fetchAll(PDO::FETCH_NUM) as [$t, $sql]) {
            $out[$t][] = $sql;
        }

        return $out;
    }

    private function rows(PDO $pdo, string $table, bool $mysql, \Closure $write): int
    {
        if ($mysql) {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false); // строки по одной, а не вся таблица в память
        }
        try {
            $st = $pdo->query("SELECT * FROM {$table}");
            $n = 0;
            $batch = [];
            $size = 0;
            $flush = function () use (&$batch, &$size, $table, $write): void {
                if ($batch) {
                    $write("INSERT INTO {$table} VALUES\n".implode(",\n", $batch).";\n");
                    $batch = [];
                    $size = 0;
                }
            };
            while ($row = $st->fetch(PDO::FETCH_NUM)) {
                $line = '('.implode(',', array_map(fn ($v) => match (true) {
                    $v === null => 'NULL',
                    is_int($v), is_float($v) => json_encode($v),
                    is_string($v) && ! mb_check_encoding($v, 'UTF-8') => ($mysql ? '0x' : "x'").bin2hex($v).($mysql ? '' : "'"),
                    default => $pdo->quote((string) $v),
                }, $row)).')';
                $batch[] = $line;
                $size += strlen($line);
                $n++;
                if ($size > 500_000) { // меньше max_allowed_packet любого сервера
                    $flush();
                }
            }
            $flush();
            $st->closeCursor();

            return $n;
        } finally {
            if ($mysql) {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            }
        }
    }

    /** @return array{added: int, total: int} */
    private function files(): array
    {
        $from = public_path('uploads');
        $to = $this->dir().'/files';
        $r = ['added' => 0, 'total' => 0];
        $live = [];
        if (is_dir($from)) {
            foreach ($this->walk($from) as $f) {
                $rel = substr($f->getPathname(), strlen($from) + 1);
                if (str_starts_with($rel, 'remote/')) {
                    continue; // A595 · копии чужих картинок banq:images-remote скачает заново
                }
                $live[$rel] = true;
                $r['total']++;
                $copy = $to.'/'.$rel;
                if (is_file($copy) && filesize($copy) === $f->getSize() && filemtime($copy) >= $f->getMTime()) {
                    continue;
                }
                File::ensureDirectoryExists(dirname($copy), 0700);
                if (! copy($f->getPathname(), $copy.'.tmp') || ! rename($copy.'.tmp', $copy)) {
                    throw new RuntimeException('Не скопировать '.$rel);
                }
                $r['added']++;
            }
        }
        // удалённое с сайта держим KEEP_DELETED дней: первый раз без оригинала — ставим отметку времени файлом .gone
        if (is_dir($to)) {
            foreach ($this->walk($to) as $f) {
                $rel = substr($f->getPathname(), strlen($to) + 1);
                if (str_ends_with($rel, '.gone')) {
                    $orig = substr($rel, 0, -5);
                    if (isset($live[$orig])) {
                        @unlink($f->getPathname());
                    } elseif ($f->getMTime() < now()->subDays(self::KEEP_DELETED)->getTimestamp()) {
                        @unlink($to.'/'.$orig);
                        @unlink($f->getPathname());
                    }
                } elseif (! isset($live[$rel]) && ! is_file($f->getPathname().'.gone')) {
                    touch($f->getPathname().'.gone', now()->getTimestamp());
                }
            }
        }

        return $r;
    }

    /** @return list<\SplFileInfo> */
    private function walk(string $dir): array
    {
        $out = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && ! $f->isLink() && ! str_ends_with($f->getFilename(), '.tmp') && $f->getFilename() !== '.gitkeep') {
                $out[] = $f;
            }
        }

        return $out;
    }

    /** Ежедневные за DAILY дней, воскресные за WEEKLY недель. Последнюю копию не удаляем, даже если ей больше года. */
    private function prune(): int
    {
        $removed = 0;
        foreach (glob($this->dir().'/.db-*.tmp') ?: [] as $tmp) {
            if (filemtime($tmp) < now()->subDay()->getTimestamp()) {
                @unlink($tmp); // обрыв прошлой ночи
            }
        }
        foreach (array_slice($this->all(), 1) as $b) {
            $at = now()->setDate((int) substr($b['file'], 3, 4), (int) substr($b['file'], 7, 2), (int) substr($b['file'], 9, 2))->startOfDay();
            $keep = $at->gt(now()->subDays(self::DAILY)) || ($at->isSunday() && $at->gt(now()->subWeeks(self::WEEKLY)));
            if (! $keep && @unlink($this->dir().'/'.$b['file'])) {
                $removed++;
            }
        }

        return $removed;
    }
}
