# World Class (standalone, без 1С)

Backend мобильного приложения World Class + админка Voyager. В этой версии **все данные хранятся в нашей БД**
и редактируются из админки; интеграции с 1С нет. SMS отправляются через провайдера «Казинфотех» (пока заглушка).

## Установка (свежая БД)

```bash
composer install
cp .env.example .env && php artisan key:generate   # настроить DB_*, ADMIN_PASSWORD
php artisan migrate --seed          # схема + роли/права/меню/BREAD админки + первый админ
php artisan storage:link
php artisan db:seed --class=DemoDataSeeder   # (необязательно) демо-клуб, тариф, клиент +77010000000
```

Админка: `/admin`, логин — `ADMIN_EMAIL` / `ADMIN_PASSWORD` из `.env`.
Настройки BREAD можно перезалить в любой момент: `php artisan db:seed --class=ProjectAdminSeeder`
(перезапишет ручные правки этих BREAD в конструкторе Voyager).

Язык: `APP_LOCALE=ru` (админка Voyager и тексты валидации по-русски; сообщения API всегда русские).

Документация API для фронтенда: [`docs/API.md`](docs/API.md).

Тесты: `php artisan test` (SQLite in-memory).

## Что где хранится вместо 1С

| Было в 1С | Теперь | Админка |
|---|---|---|
| Профиль: lastName, firstName, secondName, phone, email, photo, birthdate | `users`: `last_name`, `first_name`, `second_name`, `phone`, `email`, `avatar`, `birthdate`, `uid` | Пользователи |
| Клубы (gymList): uid, name, address, photo, phone, время работы, координаты | `clubs`: `uid`, `name`, `address`, `icon`, `phone`, `weekdays_time`, `holidays_time`, `latitude`, `longitude`, `is_active` | Клубы |
| Прайс-лист и карточка абонемента | `memberships` (+ JSON `tag_list`, `payment_schedule`) | Абонементы → Тарифы |
| Клубные карты клиента (membershipList) | `user_memberships`: статус, оплата, даты, посещения, остаток заморозки, владелец | Абонементы → Карты клиентов |
| Заморозка (membershipFreezing) | `membership_freezes` + правила в `MembershipFreezeService` | Абонементы → Заморозки |
| SMS-вход / регистрация (signIn, confirmPhone) | `phone_verifications` + `PhoneVerificationService` + `SmsProvider` | — |

Публичные идентификаторы в API сохранены: `gym_uid` = `clubs.uid`, `membership_uid` = `memberships.membership_uid`,
`id` текущей карты = `user_memberships.uid`.

## SMS (Казинфотех)

`App\Services\Sms\KazinfotehSmsProvider` — **заглушка**: ничего не отправляет, пишет текст в лог
(`KAZINFOTEH_LOG_MESSAGES`). Для подключения реального API замените тело `send()`; креды уже в `config/sms.php`.
На тестовом стенде без SMS задайте `SMS_FIXED_CODE=1234`. **На проде это поле должно быть пустым.**

Ограничения: код 4 цифры, живёт 5 минут, повтор не чаще раза в 60 с, 5 попыток ввода, throttle по IP.

## Изменения в API

Все существующие эндпоинты сохранили пути и форму ответа. Дополнения:
`PUT /api/user/profile` (ФИО, дата рождения, email), `POST /api/user/profile/photo`, `GET /api/my-memberships`;
в профиль добавлены `uid, first_name, last_name, second_name, birthdate`; в клуб — `phone, weekdays_time, holidays_time, coords`;
`/api/memberships` фильтруется по `gym_id` (uid клуба) или `club_id`.
Ответ send-code теперь `{message, expires_in, resend_in}`; неверный код → 403, устаревший → 422, лимиты → 429.

## Заметки по админке

- Телефон клиента нормализуется к `+7XXXXXXXXXX` и проверяется на уникальность.
- Выдача карты клиенту: «Карты клиентов» → выбрать клиента и тариф — название, клуб, остаток заморозки,
  посещения и дата окончания подставятся из тарифа.
- Запись в «Заморозки», созданная вручную, только фиксирует историю: дни и срок карты она не меняет
  (правьте поля карты). Через API (`/api/membership/freeze`) дни списываются, а срок продлевается автоматически.
