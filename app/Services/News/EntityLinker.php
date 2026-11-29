<?php

namespace App\Services\News;

use App\Models\Bank;
use App\Models\PaymentSystem;
use Illuminate\Support\Collection;

/**
 * A100 · Связи новости с сущностями по тексту: банки страны источника (название, короткое имя, алиасы, код)
 * и платёжные системы (название, алиасы). Целые слова; к кириллическому имени — до трёх букв окончания
 * («Халыка», «Отбасы банка»). Код банка (BCC, FFIN) — только заглавными. Модератор правит связи вручную.
 */
class EntityLinker
{
    /** Слишком общие слова — не повод связывать. */
    private const STOP = ['банк', 'bank', 'банка', 'кредит', 'credit', 'home', 'freedom', 'card', 'pay'];

    private array $memo = [];

    /** @return array{bank: list<int>, payment_system: list<int>} */
    public function link(string $text, ?int $countryId): array
    {
        return [
            'bank' => $this->match($text, $this->bankTerms($countryId)),
            'payment_system' => $this->match($text, $this->systemTerms()),
        ];
    }

    /** @param  array<int, array{0: list<string>, 1: list<string>}>  $terms id => [слова без учёта регистра, коды с учётом] */
    private function match(string $text, array $terms): array
    {
        $ids = [];
        foreach ($terms as $id => [$words, $codes]) {
            foreach ($codes as $c) {
                if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($c, '/').'(?![\p{L}\p{N}])/u', $text)) {
                    $ids[] = $id;

                    continue 2;
                }
            }
            foreach ($words as $w) {
                $tail = preg_match('/\p{Cyrillic}$/u', $w) ? '[а-яё]{0,3}' : '';
                if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($w, '/').$tail.'(?![\p{L}\p{N}])/iu', $text)) {
                    $ids[] = $id;

                    continue 2;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    private function bankTerms(?int $countryId): array
    {
        return $this->memo['b'.$countryId] ??= Bank::query()->when($countryId, fn ($q) => $q->where('country_id', $countryId))->get()
            ->mapWithKeys(fn (Bank $b) => [$b->id => $this->terms([$b->name, $b->short_name, ...($b->aliases ?? [])], [$b->code])])->all();
    }

    private function systemTerms(): array
    {
        return $this->memo['ps'] ??= PaymentSystem::query()->get()
            ->mapWithKeys(fn (PaymentSystem $p) => [$p->id => $this->terms([$p->name, $p->short_name, ...($p->aliases ?? [])], [])])->all();
    }

    private function terms(array $names, array $codes): array
    {
        $all = Collection::make($names)->filter()->map(fn ($n) => trim((string) $n))
            ->filter(fn ($n) => mb_strlen($n) >= 3 && ! in_array(mb_strtolower($n), self::STOP, true))->unique();
        // Короткие имена (Visa, Мир, RBK) — с учётом регистра, как коды: иначе «мир» ловит обычное слово
        $words = $all->filter(fn ($n) => mb_strlen($n) > 4)->values()->all();
        $short = $all->filter(fn ($n) => mb_strlen($n) <= 4)->values()->all();
        // Код — только «настоящий» (3+ знака, заглавные)
        $codes = array_values(array_unique([...$short, ...array_filter($codes, fn ($c) => $c && strlen($c) >= 3 && strtoupper($c) === $c && ! in_array(strtolower($c), self::STOP, true))]));

        return [$words, $codes];
    }
}
