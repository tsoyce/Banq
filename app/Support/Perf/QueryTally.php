<?php

namespace App\Support\Perf;

use Illuminate\Database\Events\QueryExecuted;

/**
 * A277 · Счётчик SQL-запросов одного показа страницы — единый для тестов бюджета (PerformanceBudgetTest),
 * консольного замера (banq:perf) и журнала медленных запросов (PerfWatch). Методология — docs/PERFORMANCE.md.
 *
 * Повторы считаются по тексту SQL без значений: N+1 выглядит как один и тот же запрос с разными id.
 */
class QueryTally
{
    /** @var array<string, array{n: int, ms: float}> */
    private array $bySql = [];

    private int $count = 0;

    private float $ms = 0.0;

    public function record(QueryExecuted $e): void
    {
        $this->count++;
        $this->ms += $e->time;
        $sql = $e->sql;
        $this->bySql[$sql] ??= ['n' => 0, 'ms' => 0.0];
        $this->bySql[$sql]['n']++;
        $this->bySql[$sql]['ms'] += $e->time;
    }

    public function count(): int
    {
        return $this->count;
    }

    public function ms(): float
    {
        return round($this->ms, 1);
    }

    /** Сколько раз повторился самый частый запрос. */
    public function maxRepeat(): int
    {
        return $this->bySql ? max(array_column($this->bySql, 'n')) : 0;
    }

    /** Запросы к information_schema (Schema::hasTable / hasColumn) — на витрине их быть не должно. */
    public function schemaQueries(): int
    {
        $n = 0;
        foreach ($this->bySql as $sql => $s) {
            if (stripos($sql, 'information_schema') !== false || stripos($sql, 'sqlite_master') !== false
                || stripos($sql, 'pragma_table') !== false) {
                $n += $s['n'];
            }
        }

        return $n;
    }

    /** @return list<array{sql: string, n: int, ms: float}> самые частые запросы */
    public function top(int $limit = 5): array
    {
        $rows = [];
        foreach ($this->bySql as $sql => $s) {
            $rows[] = ['sql' => $sql, 'n' => $s['n'], 'ms' => round($s['ms'], 1)];
        }
        usort($rows, fn ($a, $b) => [$b['n'], $b['ms']] <=> [$a['n'], $a['ms']]);

        return array_slice($rows, 0, $limit);
    }
}
