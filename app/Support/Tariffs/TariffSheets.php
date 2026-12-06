<?php

namespace App\Support\Tariffs;

use App\Enums\CardKind;
use App\Enums\LoanKind;
use App\Models\ServicePackage;

/**
 * A330 · Тарифы таблицей: какие поля продукта — тарифы, как их подписать и сгруппировать.
 * Каждая таблица — вид на сущность обмена (App\Services\Exchange): строки грузит и пишет тот же движок,
 * что и общая «Таблица» (A39), здесь только колонки. Первые `frozen` колонок закреплены слева.
 *
 * unit: cur — валюта страны, % — проценты, дн./мес. — как есть. labels — подписи значений перечислений.
 */
final class TariffSheets
{
    /** @return array<string, array{entity: string, label: string, icon: string, frozen: int, rows: bool, current?: bool, groups: list<array{label: string, cols: array<string, array>}>}> */
    public static function all(): array
    {
        $cardKinds = collect(CardKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all();
        $loanKinds = collect(LoanKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all();

        return [
            'cards' => ['entity' => 'cards', 'label' => 'Карты', 'icon' => 'card', 'frozen' => 2, 'rows' => false, 'groups' => [
                ['label' => '', 'cols' => ['bank' => ['Банк', 'w' => 96], 'name' => ['Карта', 'w' => 190], 'kind' => ['Вид', 'labels' => $cardKinds, 'w' => 112]]],
                ['label' => 'Обслуживание', 'cols' => ['issue_fee' => ['Выпуск', 'unit' => 'cur'], 'annual_fee' => ['В год', 'unit' => 'cur'], 'monthly_fee' => ['В месяц', 'unit' => 'cur'], 'fee_note' => ['Условие', 'w' => 200]]],
                ['label' => 'Кэшбэк и остаток', 'cols' => ['cashback_base' => ['Базовый', 'unit' => '%'], 'cashback_max' => ['До', 'unit' => '%'], 'cashback_note' => ['Условие', 'w' => 200], 'balance_rate' => ['На остаток', 'unit' => '%']]],
                ['label' => 'Кредит', 'cols' => ['credit_limit_max' => ['Лимит до', 'unit' => 'cur', 'w' => 120], 'grace_days' => ['Льготный', 'unit' => 'дн.'], 'credit_rate' => ['Ставка', 'unit' => '%'], 'credit_rate_effective' => ['ГЭСВ', 'unit' => '%'], 'min_payment' => ['Мин. платёж', 'unit' => '%', 'w' => 112]]],
                ['label' => 'Наличные и переводы', 'cols' => ['free_cash_limit' => ['Снятие без комиссии', 'unit' => 'cur', 'w' => 150], 'cash_fee' => ['Снятие', 'w' => 160], 'transfer_fee' => ['Переводы', 'w' => 160]]],
            ]],
            'packages' => ['entity' => 'service_packages', 'label' => 'Пакеты', 'icon' => 'gift', 'frozen' => 2, 'rows' => false, 'groups' => [
                ['label' => '', 'cols' => ['bank' => ['Банк', 'w' => 96], 'name' => ['Пакет', 'w' => 200], 'segment' => ['Сегмент', 'labels' => ServicePackage::SEGMENTS, 'w' => 130]]],
                ['label' => 'Обслуживание', 'cols' => ['monthly_fee' => ['В месяц', 'unit' => 'cur'], 'annual_fee' => ['В год', 'unit' => 'cur'], 'fee_note' => ['Бесплатно, если', 'w' => 320]]],
            ]],
            'deposits' => ['entity' => 'deposit_rates', 'label' => 'Вклады', 'icon' => 'piggy', 'frozen' => 2, 'rows' => true, 'current' => true, 'groups' => [
                ['label' => '', 'cols' => ['bank' => ['Банк', 'w' => 96], 'product' => ['Вклад', 'w' => 220]]],
                ['label' => 'Условие', 'cols' => ['currency' => ['Валюта', 'w' => 80], 'term_months' => ['Срок', 'unit' => 'мес.', 'w' => 88], 'amount_from' => ['Сумма от', 'unit' => 'cur', 'w' => 120], 'amount_to' => ['Сумма до', 'unit' => 'cur', 'w' => 120]]],
                ['label' => 'Ставка', 'cols' => ['rate' => ['Ставка', 'unit' => '%'], 'effective_rate' => ['ГЭСВ', 'unit' => '%'], 'valid_from' => ['С даты', 'w' => 116]]],
            ]],
            'loans' => ['entity' => 'loans', 'label' => 'Кредиты', 'icon' => 'loan', 'frozen' => 2, 'rows' => false, 'groups' => [
                ['label' => '', 'cols' => ['bank' => ['Банк', 'w' => 96], 'name' => ['Кредит', 'w' => 200], 'kind' => ['Вид', 'labels' => $loanKinds, 'w' => 140]]],
                ['label' => 'Ставка', 'cols' => ['rate_from' => ['От', 'unit' => '%'], 'rate_to' => ['До', 'unit' => '%'], 'effective_rate_from' => ['ГЭСВ от', 'unit' => '%'], 'effective_rate_to' => ['ГЭСВ до', 'unit' => '%']]],
                ['label' => 'Сумма и срок', 'cols' => ['amount_min' => ['Сумма от', 'unit' => 'cur', 'w' => 120], 'amount_max' => ['Сумма до', 'unit' => 'cur', 'w' => 120], 'term_min' => ['Срок от', 'unit' => 'мес.'], 'term_max' => ['Срок до', 'unit' => 'мес.']]],
                ['label' => 'Комиссии', 'cols' => ['issue_fee' => ['За выдачу', 'unit' => '%'], 'fee_note' => ['Прочие', 'w' => 220]]],
            ]],
        ];
    }

    public static function find(string $kind): ?array
    {
        return self::all()[$kind] ?? null;
    }

    /** Сущности обмена, чьи правки пишутся в историю. */
    public static function entities(): array
    {
        return array_column(self::all(), 'entity');
    }

    /** Поля-тарифы сущности (без ключевых: банк, название, вид). */
    public static function fields(string $entity): array
    {
        foreach (self::all() as $sheet) {
            if ($sheet['entity'] === $entity) {
                return array_keys(array_merge(...array_map(fn ($g) => $g['label'] === '' ? [] : $g['cols'], $sheet['groups'])));
            }
        }

        return [];
    }
}
