# Переезд bank.tsoy.in → tsoy.in (A252, A317)

Проверено на боевом 06.12.2026. Порядок ниже — рабочий план переключения.

## Готовность

| Что | Состояние |
|---|---|
| DNS | tsoy.in, www.tsoy.in, bank.tsoy.in, old.tsoy.in → 45.131.40.141 |
| SSL tsoy.in | Let's Encrypt, tsoy.in + www.tsoy.in, до 22.01.2027, автопродление |
| PHP | tsoy.in и bank.tsoy.in уже в одном пуле `php84w-tsoy`; nginx всё отдаёт в Apache, значит `/wp-content/…` дойдёт до Laravel |
| База | MySQL |
| Обложки | «потеряно 0» (73 на месте, у 27 не было и на WordPress) |
| Картинки в текстах | ссылок на old.tsoy.in и bank.tsoy.in нет; в публикации `visa-com-kz-dlya-derzhateley-s-kazahstana-ili-zhe` две ссылки Jetpack `i2.wp.com/tsoy.in/…/2020/02/image-1.png`, `image-2.png` — битые уже сейчас, файлы есть только на old.tsoy.in |
| SSO | на боевом не подключён (в настройках нет client_id) — подключать сразу с адресами tsoy.in |
| Почта | MX tsoy.in — Microsoft 365, от сайта не зависит |
| WordPress | `/home/tsoy/sites/tsoy.in`, 839 МБ, база `tsoy_db`; 29 комментариев не переносились |

## Код (A317)

- Ссылки, canonical, RSS, `/sitemap.xml`, адреса SSO (`/sso/callback`, `/sso/backchannel`) строятся от `APP_URL` или адреса запроса.
- **`CanonicalHost`**: хосты из `BANQ_HOST_ALIASES` → один 301 на `APP_URL` с тем же путём и запросом (только GET/HEAD). Поэтому bank.tsoy.in и www.tsoy.in перенаправляются без отдельных vhost и правил в панели: их корень и так смотрит в Banq. Пусто — выключено.
- Автодеплой проверяет `https://tsoy.in/up`: этот адрес отвечает только Laravel, поэтому до переключения выкладка этой ветки провалит проверку. Ветку сливать после шага 2.
- `deploy/banq-deploy`: по умолчанию `https://tsoy.in`; копию на сервере переустановить (`DEPLOY.md`).

## Переключение

1. **Бэкап WordPress** (Claude): файлы `/home/tsoy/sites/tsoy.in` и дамп `tsoy_db` → `/var/backups/tsoy-in-wp/`, вне папки сайта.
2. **Панель BrainyCP** (владелец): сайт tsoy.in → корень `/home/tsoy/sites/banqofbank/public`, PHP 8.4 (тот же пул). SSL не трогать. Правила `/dkz` и `/dru` (донаты) в nginx tsoy.in должны остаться.
3. **Слить PR A317** → автодеплой.
4. **`.env` на сервере** (Claude): `APP_URL=https://tsoy.in`, `BANQ_HOST_ALIASES=bank.tsoy.in,www.bank.tsoy.in,www.tsoy.in`, `artisan optimize:clear`; переустановить `/usr/local/sbin/banq-deploy`. Сессии привязаны к домену: всем войти заново.
5. **Проверка**: главная, `/blog`, три старых адреса из «Сайт → Редиректы», `/wp-content/uploads/…jpg` → 301, `/feed`, `/sitemap.xml`, `/robots.txt`, `https://bank.tsoy.in/blog?x=1` → 301 на tsoy.in, `/dkz`, вход в админку, Actions → Deploy → Run workflow.
6. **SSO** (владелец, в id.tsoy.my): адрес портала `https://tsoy.in`, возврат `https://tsoy.in/sso/callback`, выход по каналу `https://tsoy.in/sso/backchannel`; затем ссылка установки → Banq «Сайт → Вход через TSOY ID».
7. **Поисковики** (владелец): Google Search Console и Яндекс Вебмастер — tsoy.in, отправить `https://tsoy.in/sitemap.xml`; для bank.tsoy.in в Вебмастере — «Переезд сайта».

## WordPress: консервация и удаление

| Сайт | Когда закрыть |
|---|---|
| tsoy.in (WordPress) | Закрыт шагом 2: папка `/home/tsoy/sites/tsoy.in` остаётся на месте нетронутой, бэкап — шаг 1. Удалять папку и базу — не раньше чем через месяц, по согласию владельца. |
| old.tsoy.in (копия) | После того как две картинки Jetpack (см. «Готовность») перенесены, а «Обложки» и «Дотянуть картинки» показывают 0 потерь. Затем пароль или `noindex` на месяц, потом бэкап и удаление. |

Перед удалением любого из них: журнал ошибок tsoy.in — нет ли запросов к `old.tsoy.in` или `/wp-content` без редиректа; на старом сайте удалить `log_file_2020-10-04…txt` (найден при переносе). Комментарии WordPress (29) — выгрузить до удаления базы, если нужны.

Откат шага 2: вернуть в панели корень tsoy.in на `/home/tsoy/sites/tsoy.in`, в `.env` — прежний `APP_URL` и пустой `BANQ_HOST_ALIASES`.
