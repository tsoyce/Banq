<?php

namespace App\Services\Reviews;

use App\Models\Bank;
use App\Models\Card;
use App\Models\DepositProduct;
use App\Models\Loan;
use App\Models\PaymentSystem;
use App\Models\ServicePackage;
use App\Support\CurrentCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A90 · Что можно оценить в народном рейтинге: банк, вклад, карта, пакет услуг, платёжная система.
 * Ключи — те же короткие имена morph map, что у избранного и связей публикаций (bank, deposit, card, loan…).
 * У каждого вида — подписи, критерии оценки (1–5, необязательные), адрес страницы, банк и страна предмета.
 * Новый вид продукта (кредиты и т. п.) добавляется сюда одной записью — форма, лента, модерация и рейтинг подхватят его сами.
 */
class ReviewTargets
{
    public const TYPES = [
        'bank' => [
            'class' => Bank::class, 'label' => 'Банки', 'one' => 'Банк', 'acc' => 'банк', 'about' => 'о банке', 'route' => 'banks.show', 'icon' => 'bank',
            'criteria' => ['service' => 'Обслуживание', 'app' => 'Приложение', 'terms' => 'Условия и тарифы', 'support' => 'Поддержка'],
        ],
        'deposit' => [
            'class' => DepositProduct::class, 'label' => 'Вклады', 'one' => 'Вклад', 'acc' => 'вклад', 'about' => 'о вкладе', 'route' => 'deposits.show', 'icon' => 'percent',
            'criteria' => ['yield' => 'Доходность', 'opening' => 'Открытие', 'access' => 'Пополнение и снятие', 'payout' => 'Выплата процентов'],
        ],
        'card' => [
            'class' => Card::class, 'label' => 'Карты', 'one' => 'Карта', 'acc' => 'карту', 'about' => 'о карте', 'route' => 'cards.show', 'icon' => 'card',
            'criteria' => ['cashback' => 'Кешбэк и бонусы', 'fees' => 'Обслуживание и комиссии', 'app' => 'Приложение', 'support' => 'Поддержка'],
        ],
        // A94 · кредиты (A80–A87)
        'loan' => [
            'class' => Loan::class, 'label' => 'Кредиты', 'one' => 'Кредит', 'acc' => 'кредит', 'about' => 'о кредите', 'route' => 'loans.show', 'icon' => 'loan',
            'criteria' => ['rate' => 'Ставка и переплата', 'approval' => 'Одобрение и выдача', 'transparency' => 'Прозрачность условий', 'repayment' => 'Погашение и обслуживание'],
        ],
        'package' => [
            'class' => ServicePackage::class, 'label' => 'Пакеты услуг', 'one' => 'Пакет услуг', 'acc' => 'пакет', 'about' => 'о пакете', 'route' => 'packages.show', 'icon' => 'layers',
            'criteria' => ['value' => 'Выгода за цену', 'perks' => 'Привилегии', 'service' => 'Обслуживание'],
        ],
        'payment_system' => [
            'class' => PaymentSystem::class, 'label' => 'Платёжные системы', 'one' => 'Платёжная система', 'acc' => 'платёжную систему', 'about' => 'о платёжной системе', 'route' => 'payment-systems.show', 'icon' => 'globe',
            'criteria' => ['acceptance' => 'Где принимают', 'perks' => 'Привилегии', 'abroad' => 'За границей'],
        ],
    ];

    /** Как давно клиент — подписи для формы и отзыва. */
    public const USAGE = ['lt6m' => 'меньше полугода', '1y' => 'до года', '3y' => '1–3 года', '3y+' => 'больше 3 лет'];

    public static function has(?string $type): bool
    {
        return $type !== null && isset(self::TYPES[$type]);
    }

    public static function meta(string $type): array
    {
        return self::TYPES[$type];
    }

    /** @return array<string, string> */
    public static function criteria(string $type): array
    {
        return self::TYPES[$type]['criteria'] ?? [];
    }

    public static function typeOf(Model $model): ?string
    {
        foreach (self::TYPES as $key => $t) {
            if ($model instanceof $t['class']) {
                return $key;
            }
        }

        return null;
    }

    /** Найти предмет по виду и адресу (slug) — только видимый на сайте. */
    public static function find(string $type, string $slug): ?Model
    {
        if (! self::has($type)) {
            return null;
        }

        return self::visible($type, (self::TYPES[$type]['class'])::query())->where('slug', $slug)->first();
    }

    /** Ограничить запрос предметами, которые открыты на витрине. */
    public static function visible(string $type, Builder $q): Builder
    {
        return match ($type) {
            'bank' => $q->where('status', 'active'),
            'deposit' => $q->where('is_active', true)->whereHas('bank', fn ($b) => $b->where('status', 'active')),
            default => $q->where('is_active', true)->when($type !== 'payment_system', fn ($w) => $w->whereHas('bank', fn ($b) => $b->where('status', 'active'))),
        };
    }

    public static function isVisible(Model $model): bool
    {
        $type = self::typeOf($model);

        return $type !== null && self::visible($type, $model->newQuery())->whereKey($model->getKey())->exists();
    }

    public static function name(?Model $model): string
    {
        if (! $model) {
            return 'удалённый предмет';
        }

        return method_exists($model, 'displayName') ? $model->displayName() : (string) $model->name;
    }

    public static function url(?Model $model): ?string
    {
        $type = $model ? self::typeOf($model) : null;

        return $type ? route(self::TYPES[$type]['route'], $model->slug) : null;
    }

    /** Банк предмета: сам банк, банк продукта или null (платёжная система). */
    public static function bankId(Model $model): ?int
    {
        return match (true) {
            $model instanceof Bank => $model->id,
            $model instanceof PaymentSystem => null,
            default => $model->bank_id ? (int) $model->bank_id : null,
        };
    }

    /** Страна отзыва: страна банка; у международного предмета — выбранная на витрине. */
    public static function countryId(Model $model): ?int
    {
        $bankId = self::bankId($model);
        if ($bankId) {
            return Bank::query()->whereKey($bankId)->value('country_id');
        }

        return app(CurrentCountry::class)->id();
    }
}
