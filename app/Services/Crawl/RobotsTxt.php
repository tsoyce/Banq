<?php

namespace App\Services\Crawl;

/**
 * A100 · Разбор robots.txt: группа для нашего агента (BanqBot) или «*», Allow/Disallow по самому длинному совпадению,
 * шаблоны * и $, Crawl-delay. Без файла (404) — можно всё; 401/403 — нельзя ничего (как у Google).
 */
final class RobotsTxt
{
    /** @param list<array{0: bool, 1: string}> $rules [разрешено?, шаблон] */
    public function __construct(private array $rules = [], public readonly ?float $delay = null, public readonly bool $denyAll = false) {}

    /** A109 · Для кеша — только массив: кеш с serializable_classes=false объекты не восстанавливает. */
    public function toArray(): array
    {
        return ['rules' => $this->rules, 'delay' => $this->delay, 'deny_all' => $this->denyAll];
    }

    public static function fromArray(mixed $a): self
    {
        return is_array($a) ? new self((array) ($a['rules'] ?? []), isset($a['delay']) ? (float) $a['delay'] : null, (bool) ($a['deny_all'] ?? false)) : new self;
    }

    public static function parse(string $text, string $agent): self
    {
        $agent = strtolower($agent);
        $groups = [];      // [agents[], rules[], delay]
        $current = null;
        $lastWasAgent = false;
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if (! str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            $k = strtolower($k);
            if ($k === 'user-agent') {
                if (! $lastWasAgent || $current === null) {
                    $groups[] = ['agents' => [], 'rules' => [], 'delay' => null];
                    $current = array_key_last($groups);
                }
                $groups[$current]['agents'][] = strtolower($v);
                $lastWasAgent = true;

                continue;
            }
            $lastWasAgent = false;
            if ($current === null) {
                continue;
            }
            if ($k === 'disallow' || $k === 'allow') {
                if ($v !== '' || $k === 'allow') {
                    $groups[$current]['rules'][] = [$k === 'allow', $v];
                }
            } elseif ($k === 'crawl-delay' && is_numeric($v)) {
                $groups[$current]['delay'] = (float) $v;
            }
        }

        $pick = null;
        foreach ($groups as $g) {
            foreach ($g['agents'] as $a) {
                if ($a !== '*' && str_contains($agent, $a)) {
                    $pick = $g;
                    break 2;
                }
            }
        }
        $pick ??= collect($groups)->first(fn ($g) => in_array('*', $g['agents'], true));

        return new self($pick['rules'] ?? [], $pick['delay'] ?? null);
    }

    public function allows(string $url): bool
    {
        if ($this->denyAll) {
            return false;
        }
        $path = (parse_url($url, PHP_URL_PATH) ?: '/').(($q = parse_url($url, PHP_URL_QUERY)) ? '?'.$q : '');
        $best = null;
        $bestLen = -1;
        foreach ($this->rules as [$allow, $pattern]) {
            if ($pattern === '') {
                continue;
            }
            $re = '#^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($pattern, '#')).'#';
            if (preg_match($re, $path) && strlen($pattern) >= $bestLen) {
                // при равной длине Allow важнее
                if (strlen($pattern) > $bestLen || $allow) {
                    $best = $allow;
                }
                $bestLen = strlen($pattern);
            }
        }

        return $best ?? true;
    }
}
