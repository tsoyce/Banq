# Копии и восстановление (A588)

| Что | Когда | Где | Сколько хранится |
|---|---|---|---|
| База и `.env` | перед каждой выкладкой (`deploy/banq-deploy`) | `/var/backups/banq/` | последние 15 |
| База | каждую ночь, 02:40 (`banq:backup`) | `storage/app/backups/db-ГГГГММДД-ЧЧММСС.sql.gz` | 14 дней и 8 воскресных |
| Картинки `public/uploads` | той же ночью, только новые | `storage/app/backups/files/` | удалённые с сайта — ещё 60 дней |

Обе папки — на том же сервере. На случай потери сервера скачивай копию базы раз в месяц:
админка → «Сайт → База данных» → «Копии» → «Скачать». В ней почта и хеши паролей — храни как пароль.
`.env` в ночную копию не входит: там ключ шифрования (`APP_KEY`), без него не прочитать сохранённые ключи почты и TSOY ID.

## Проверить

```bash
php artisan banq:backup --check=db-20261222-024000.sql.gz
```

Каждая копия проверяется сразу после записи: дошла ли до конца, сошлось ли число строк. Полное восстановление с побайтовым
сравнением таблиц проверяет `BackupTest` на SQLite и на MariaDB при каждом PR.

## Восстановить базу (MySQL / MariaDB)

Копия — обычный SQL: таблицы из неё заменяются, остальные не трогаются.

```bash
cd /home/tsoy/sites/banqofbank
php artisan down
gunzip -c storage/app/backups/db-….sql.gz | mysql -u ПОЛЬЗОВАТЕЛЬ -p БАЗА
php artisan migrate --force && php artisan cache:clear
php artisan up
```

Без консоли — phpMyAdmin → «Импорт» → файл `.sql.gz`.

## Вернуть картинки

```bash
cp -rn storage/app/backups/files/. public/uploads/
find public/uploads -name '*.gone' -delete
```
