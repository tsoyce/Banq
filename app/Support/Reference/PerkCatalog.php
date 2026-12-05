<?php

namespace App\Support\Reference;

/**
 * A299 · Справочник плюшек для «Заполнить из справочника» в админке: международные программы бизнес-залов
 * и типовые страховки и сервисы карт. Без цифр (число залов, суммы покрытия) — они меняются, их вписывает автор.
 */
class PerkCatalog
{
    public const ALL = [
        'priority-pass' => ['kind' => 'lounge', 'name' => 'Priority Pass', 'provider' => 'Collinson', 'website' => 'https://www.prioritypass.com',
            'summary' => 'Бизнес-залы, рестораны и спа в аэропортах по карте участника.'],
        'loungekey' => ['kind' => 'lounge', 'name' => 'LoungeKey', 'provider' => 'Collinson', 'website' => 'https://www.loungekey.com',
            'summary' => 'Доступ в бизнес-залы по самой банковской карте, без отдельной карты участника.'],
        'dragonpass' => ['kind' => 'lounge', 'name' => 'DragonPass', 'provider' => 'DragonPass', 'website' => 'https://www.dragonpass.com',
            'summary' => 'Бизнес-залы и сервисы аэропортов через приложение или карту.'],
        'mastercard-travel-pass' => ['kind' => 'lounge', 'name' => 'Mastercard Travel Pass', 'provider' => 'DragonPass', 'website' => 'https://www.mastercard.com',
            'summary' => 'Программа Mastercard для премиальных карт: бизнес-залы и скидки в аэропортах.'],
        'visa-airport-companion' => ['kind' => 'lounge', 'name' => 'Visa Airport Companion', 'provider' => 'Collinson', 'website' => 'https://www.visaairportcompanion.com',
            'summary' => 'Программа Visa для премиальных карт: бизнес-залы по приложению.'],
        'travel-insurance' => ['kind' => 'insurance', 'name' => 'Страховка путешественника',
            'summary' => 'Медицинские расходы за границей, багаж, задержка рейса.'],
        'purchase-protection' => ['kind' => 'insurance', 'name' => 'Защита покупок',
            'summary' => 'Возмещение, если купленная картой вещь сломалась или украдена.'],
        'extended-warranty' => ['kind' => 'insurance', 'name' => 'Продлённая гарантия',
            'summary' => 'Гарантия производителя на покупку продлевается.'],
        'card-fraud-insurance' => ['kind' => 'insurance', 'name' => 'Страховка от мошенничества',
            'summary' => 'Возврат денег при списаниях без ведома держателя.'],
        'fast-track' => ['kind' => 'fast_track', 'name' => 'Fast Track',
            'summary' => 'Отдельная очередь на досмотре и паспортном контроле.'],
        'concierge' => ['kind' => 'concierge', 'name' => 'Консьерж-сервис',
            'summary' => 'Бронирования, билеты и поручения круглосуточно.'],
    ];
}
