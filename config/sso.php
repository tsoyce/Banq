<?php

/*
 * A280 · Вход через TSOY ID (SSO по OpenID Connect).
 * Издатель и запасной вход — в .env (файл на сервере), а client_id и секрет — в админке
 * «Сайт → Вход через TSOY ID»: их выдаёт ссылка установки из карточки портала в SSO.
 */
return [
    // Адрес SSO. Меняется только вместе с карточкой портала на той стороне.
    'issuer' => rtrim((string) env('SSO_ISSUER', 'https://id.tsoy.my'), '/'),

    // Запасной вход по паролю — потолок. A392: тумблер в админке может только закрыть форму внутри него;
    // false закрывает и форму, и аварийный /login/staff — угнанная админка не откроет себе вторую дверь.
    'local_login' => (bool) env('SSO_LOCAL_LOGIN', true),

    'scopes' => 'openid profile email phone roles',

    // Ключи подписи SSO кешируются на сутки (integration.md §1).
    'jwks_ttl' => 86400,

    // Допуск на расхождение часов при проверке exp/iat.
    'leeway' => 60,
];
