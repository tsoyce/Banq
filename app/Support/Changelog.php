<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

/**
 * A110 · Журнал изменений сайта (что нового для посетителя).
 *
 * Источник — файлы `changelog/<номер PR>.md` в корне проекта: front matter (date, title,
 * journal, summary, необязательный version) + Markdown с разделами «### Новое / Улучшено /
 * Исправлено / Техническое». Номер файла = номер PR, версия = «0.<номер>», если не задана явно.
 * Текущая версия — у файла с наибольшим номером. Что реально стоит на сервере (коммит, время
 * выкладки) — `storage/app/release.json`, его пишет deploy.sh.
 */
class Changelog
{
    /** Виды изменений: заголовок раздела → [ключ, подпись значка]. */
    public const KINDS = [
        'новое' => ['new', 'Новое'],
        'улучшено' => ['improved', 'Улучшено'],
        'исправлено' => ['fixed', 'Исправлено'],
        'техническое' => ['tech', 'Техническое'],
    ];

    public static function dir(): string
    {
        return config('banq.changelog.path', base_path('changelog'));
    }

    /**
     * Все выпуски, новые сверху.
     *
     * @return list<array{number:int, version:string, anchor:string, date:Carbon, title:string, summary:?string, journal:?string, html:string, kinds:array<string,int>, file:string}>
     */
    public static function releases(): array
    {
        $files = glob(self::dir().'/*.md') ?: [];
        $sig = md5(implode('|', array_map(fn ($f) => basename($f).':'.filemtime($f).':'.filesize($f), $files)));

        // в кэше — только скаляры: кэш Laravel не восстанавливает объекты (serializable_classes), дата — строкой
        $rows = Cache::remember('changelog.'.$sig, now()->addDay(), function () use ($files) {
            $out = [];
            foreach ($files as $file) {
                if ($r = self::parse($file)) {
                    $out[] = ['date' => $r['date']->toDateString()] + $r;
                }
            }
            usort($out, fn ($a, $b) => $b['number'] <=> $a['number']);

            return $out;
        });

        return array_map(fn ($r) => ['date' => Carbon::parse($r['date'])] + $r, $rows);
    }

    /** Последний выпуск (текущая версия сайта) или null, если журнал пуст. */
    public static function current(): ?array
    {
        return self::releases()[0] ?? null;
    }

    public static function version(): ?string
    {
        return self::current()['version'] ?? null;
    }

    /** Выпуск «свежий» — вышел за последние 3 дня (точка «новое» у версии в подвале). */
    public static function isFresh(?array $release = null): bool
    {
        $release ??= self::current();

        return $release !== null && $release['date']->greaterThanOrEqualTo(now()->subDays(3)->startOfDay());
    }

    /**
     * Что стоит на сервере: коммит и время выкладки из storage/app/release.json (пишет deploy.sh).
     *
     * @return array{sha:?string, short:?string, deployed_at:?Carbon}
     */
    public static function deployed(): array
    {
        $data = [];
        $path = storage_path('app/release.json');
        if (is_file($path)) {
            $data = json_decode((string) file_get_contents($path), true) ?: [];
        }
        $sha = isset($data['sha']) && preg_match('/^[0-9a-f]{7,40}$/', (string) $data['sha']) ? $data['sha'] : null;
        // откат автодеплоя (git reset) не переписывает release.json — верим .git, если он есть
        $head = self::gitHead();
        if ($head && $head !== $sha) {
            $sha = $head;
            $data['deployed_at'] = null;
        }
        $at = null;
        if (! empty($data['deployed_at'])) {
            try {
                $at = Carbon::parse($data['deployed_at']);
            } catch (\Throwable) {
            }
        }

        return ['sha' => $sha, 'short' => $sha ? substr($sha, 0, 7) : null, 'deployed_at' => $at];
    }

    /** Коммит рабочей копии из .git без вызова git (на сервере сайт работает в chroot). */
    public static function gitHead(): ?string
    {
        $git = base_path('.git');
        $head = @file_get_contents($git.'/HEAD');
        if ($head === false) {
            return null;
        }
        $head = trim($head);
        if (str_starts_with($head, 'ref: ')) {
            $ref = substr($head, 5);
            $sha = @file_get_contents($git.'/'.$ref);
            if ($sha === false && ($packed = @file_get_contents($git.'/packed-refs')) !== false
                && preg_match('/^([0-9a-f]{40}) '.preg_quote($ref, '/').'$/m', $packed, $m)) {
                $sha = $m[1];
            }
            $head = $sha === false ? '' : trim((string) $sha);
        }

        return preg_match('/^[0-9a-f]{40}$/', $head) ? $head : null;
    }

    /** Разбор одного файла. Ошибки формата → исключение (их ловит тест), битый файл на сайте пропускается. */
    public static function parse(string $file, bool $strict = false): ?array
    {
        try {
            return self::parseOrFail($file);
        } catch (\Throwable $e) {
            if ($strict) {
                throw $e;
            }
            report($e);

            return null;
        }
    }

    public static function parseOrFail(string $file): array
    {
        $name = basename($file, '.md');
        if (! preg_match('/^(\d+)$/', $name, $m)) {
            throw new \InvalidArgumentException("{$file}: имя файла — номер PR, например changelog/32.md");
        }
        $raw = str_replace("\r\n", "\n", (string) file_get_contents($file));
        if (! preg_match('/^---\n(.*?)\n---\n(.*)$/s', $raw, $fm)) {
            throw new \InvalidArgumentException("{$file}: нет блока --- front matter ---");
        }
        $meta = Yaml::parse($fm[1]) ?: [];
        $body = trim($fm[2]);

        foreach (['date', 'title'] as $key) {
            if (empty($meta[$key])) {
                throw new \InvalidArgumentException("{$file}: не заполнено поле {$key}");
            }
        }
        if ($body === '') {
            throw new \InvalidArgumentException("{$file}: пустой текст выпуска");
        }
        $date = is_int($meta['date']) ? Carbon::createFromTimestamp($meta['date']) : Carbon::parse((string) $meta['date']);

        $kinds = [];
        preg_match_all('/^###\s+(.+)$/mu', $body, $hs);
        foreach ($hs[1] as $h) {
            $k = self::KINDS[mb_strtolower(trim($h))] ?? null;
            if (! $k) {
                throw new \InvalidArgumentException("{$file}: раздел «{$h}» — допустимы: Новое, Улучшено, Исправлено, Техническое");
            }
            $kinds[$k[0]] = 0;
        }
        if (! $kinds) {
            throw new \InvalidArgumentException("{$file}: нужен хотя бы один раздел ### Новое / Улучшено / Исправлено / Техническое");
        }
        // число пунктов в каждом разделе — для значков «Новое · 3»
        foreach (preg_split('/^###\s+/mu', $body, -1, PREG_SPLIT_NO_EMPTY) as $chunk) {
            [$head, $rest] = array_pad(explode("\n", $chunk, 2), 2, '');
            if ($k = self::KINDS[mb_strtolower(trim($head))] ?? null) {
                $kinds[$k[0]] = preg_match_all('/^- /m', $rest);
            }
        }

        $number = (int) $m[1];
        // version берём текстом: YAML превратил бы «1.0» в число 1
        $version = isset($meta['version']) && preg_match('/^version:\s*["\']?([0-9A-Za-z.\-]+)/m', $fm[1], $vm) ? $vm[1] : '0.'.$number;

        // заголовки разделов → значки; ссылки наружу — в новой вкладке
        $html = Str::markdown($body, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
        $html = preg_replace_callback('/<h3>(.+?)<\/h3>/u', function ($h) {
            [$key, $label] = self::KINDS[mb_strtolower(trim(strip_tags($h[1])))] ?? ['tech', $h[1]];

            return '<h3 class="cl-kind is-'.$key.'">'.e($label).'</h3>';
        }, $html);

        return [
            'number' => $number,
            'version' => $version,
            'anchor' => 'v'.str_replace('.', '-', $version),
            'date' => $date,
            'title' => (string) $meta['title'],
            'summary' => isset($meta['summary']) ? (string) $meta['summary'] : null,
            'journal' => isset($meta['journal']) ? (string) $meta['journal'] : null,
            'html' => $html,
            'kinds' => $kinds,
            'file' => basename($file),
        ];
    }
}
