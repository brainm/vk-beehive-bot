## VK callback bot (PHP 8.2 + Composer)

Простой webhook для VK-бота с командами:

- `/whoami` — возвращает данные текущего callback-события
- `/help` — список доступных команд

Поддерживается проверка callback `secret`, обработка `confirmation`, nonce (антидублирование) и прокси для исходящих запросов к VK API (по умолчанию выключен).

### 1) Установка

```bash
composer install
cp .env.example .env
```

Заполните `.env`:

```dotenv
VK_BOT_TOKEN=vk1.a.your_bot_token_here
VK_API_VERSION=5.199
VK_SECRET_KEY=your_callback_secret
VK_CONFIRMATION_TOKEN=your_confirmation_token

VK_PROXY_ENABLED=false
VK_PROXY_LIST=["socks5h://user:password@127.0.0.1:1080"]
VK_TIMEOUT=10

VK_NONCE_TTL=300

BITRIX24_URL=https://your-bitrix-host
BITRIX24_TOKEN=
PEER_BITRIX=143581329:12,1085903959:7

WEBHOOK_LOG_ENABLED=false
# по умолчанию: /var/log/vk-beehive-bot/webhook.log (создаётся install.sh)
WEBHOOK_LOG_FILE=/var/log/vk-beehive-bot/webhook.log
```

### 2) Локальный запуск

```bash
php -S 0.0.0.0:8080
```

Webhook endpoint: `http://localhost:8080/hook.php`

### 3) Callback URL для VK

В настройках Callback API в VK:

- `URL`: `https://your-domain/vk-beehive-bot/hook.php`
- `Secret key`: значение `VK_SECRET_KEY`
- При подтверждении callback VK вызовет `confirmation`, и сервис вернет `VK_CONFIRMATION_TOKEN`

### 4) Команды

- `/help` — список команд
- `/whoami` — JSON-контекст события (peer, from, event, message)

### 4.1) Прокси `message_read` → all-notifications

Если в сообществе включено событие **«Прочтение сообщений»**, `hook.php` при `message_read` делает POST на all-notifications:

```dotenv
ALL_NOTIFICATIONS_ENABLED=true
ALL_NOTIFICATIONS_TOKEN=тот_же_что_VK_CALLBACK_TOKEN_в_all-notifications
ALL_NOTIFICATIONS_VK_CALLBACK_URL=https://panel.1beehive.ru/notifications/vk-callback.php
```

Заголовок: `X-Authorization: <ALL_NOTIFICATIONS_TOKEN>`. Тело — исходный JSON события VK.

### 5) Nonce (антидублирование)

Для защиты от повторной обработки события используется nonce:

- в первую очередь `event_id` из callback payload
- если `event_id` отсутствует — вычисляется fallback nonce
- nonce хранятся в `storage/nonces`
- время жизни задается `VK_NONCE_TTL` (секунды)

### 6) Прокси для VK API

Прокси выключен по умолчанию.

Чтобы включить:

```dotenv
VK_PROXY_ENABLED=true
VK_PROXY_LIST=["socks5h://user:password@127.0.0.1:1080"]
VK_TIMEOUT=15
```

Проверка доступности VK API через прокси:

`http://localhost:8080/proxy.php`

### 7) Непубличные функции

Ниже перечислены непубличные функции. Они доступны не всем пользователям и показываются в `/help` только при наличии доступа.

#### 7.1) Команды bitrix

- `bitrix start [H, HH:MM или HH:MM:SS]`
- `bitrix pause [H или HH:MM]`
- `bitrix resume [H, HH:MM или HH:MM:SS]`
- `bitrix finish [H, HH:MM или HH:MM:SS]`
- `bitrix timeman [YYYY-MM-DD]`
- `bitrix timeman YYYY-MM-DD HH:MM:SS HH:MM:SS HH:MM:SS`

Без аргумента используется текущее время. При явно заданном времени `start`, `resume` и `finish` используют указанные секунды или случайное значение от 0 до 9, если секунды пропущены. Например, `bitrix start 9` задаёт время от 09:00:00 до 09:00:09. Время определяется по часовому поясу сервера Bitrix. Для `finish` явное время относится к дате начала последнего незавершённого периода. После успешной команды возвращается табель за дату изменённого периода.

`bitrix timeman 2026-11-30 09:00:00 18:00:00 01:00:00` создаёт или обновляет завершённый рабочий день за 30 ноября с началом в 09:00, окончанием в 18:00 и часовым перерывом. Все три значения передаются вместе. Для дня без перерыва укажите `00:00:00`. Табель скрывает нулевые значения длительности и перерыва.

`start` проверяет только последний отчётный период по дате начала: если он открыт или на паузе, новый период не начинается, а в ответе указаны начало и длительность последнего периода. Если последний период завершён, более старые незавершённые записи не блокируют начало нового дня. Исключение: `start` с явным временем (например, `bitrix start 9`) исправляет начало последнего открытого сегодняшнего периода, сохраняя его статус и перерывы. Для незавершённого периода прошлой даты блокировка сохраняется.

Для этих возможностей нужно обновить также `extensions/bitrix/api.php` в проекте `admins`.

Связь пользователя VK (`from_id`) с Bitrix user id задается через `PEER_BITRIX`:

```dotenv
PEER_BITRIX=143581329:12,1085903959:7
```

Формат: `from_id:bitrix_id`, несколько пар через запятую.

#### 7.2) Команды telethon (my-telethon)

Управление Telegram через единый API vkomander (`bot_api.php`); vkomander обращается к Python my-telethon.

В `.env` vk-beehive-bot:

```dotenv
VKOMANDER_URL=https://site.com/vkomander
VKOMANDER_TOKEN=тот_же_BOT_API_TOKEN_что_в_vkomander_.env
PEER_VKOMANDER=1085903959:1
```

`PEER_VKOMANDER` — `vk_from_id:telethon_profile_id` (id строки в таблице `telethons`).

Команды (только для привязанных `from_id`):

- `telethon` — справка
- `telethon status` — статус авторизации Telegram
- `telethon relays` — контакты с включённой пересылкой; `telethon relays on|off` — глобальный переключатель профиля
- `telethon get 212 5` — последние сообщения контакта (5 по умолчанию)
- `telethon contacts имя` — поиск ID контакта vkomander (от 3 символов, до 20)
- `telethon send 212 текст сообщения` — ответ контакту `#212` в Telegram и включение relay после успешной отправки
- `telethon relay 212 on` / `off` / `true` / `false` — пересылка входящих от этого контакта в VK
- `telethon relay 212` — переключить пересылку контакта и показать новое состояние

`212` — `contacts.id` из vkomander (число в префиксе пересланных сообщений `[212] Имя: …`).

### Переход на vkomander

Бот не обращается к my-telethon напрямую. Замените `MY_TELETHON_URL`, `MY_TELETHON_TOKEN`, `PEER_MY_TELETHON` на `VKOMANDER_URL`, `VKOMANDER_TOKEN`, `PEER_VKOMANDER`. Токен должен совпадать с `BOT_API_TOKEN` vkomander; числовые привязки профилей сохраняются, если соответствуют профилям vkomander. Сервер проверяет VK-пользователя по bindings. Все ID контактов берутся из vkomander. Прежние номера my-telethon могут означать другого собеседника — используйте `telethon contacts имя`. Правила и глобальный переключатель пересылки хранятся только в vkomander; успешная отправка ответа автоматически включает relay контакта для текущей привязки, как `telethon relay 212 on`, и бот подтверждает `relay on`. Глобальный переключатель профиля не меняется. Если сообщение отправлено, но relay включить не удалось, бот подтверждает отправку и отдельно сообщает ошибку включения relay; повторять `send` не нужно.


## Matrix через vkomander

Используются существующие VKOMANDER_URL и VKOMANDER_TOKEN. В vkomander укажите
MATRIX_URL/MATRIX_TOKEN, зарегистрируйте Matrix-аккаунт и подключите его в Binding
для VK-профиля и сообщества. Дополнительная PEER_* карта Matrix не нужна:
выбор аккаунта и проверка владельца выполняются сервером по vk_from_id и group_id.

Команды: `matrix status`, `matrix sync`, `matrix contacts [поиск]`,
`matrix send <contact_id> <текст>`. Sync загружает комнаты в контакты vkomander;
в send используется их числовой ID. Matrix transaction_id стабилен для повторной
доставки одного VK-события. Автоматического повтора отправки нет; при неизвестном
результате сначала проверьте комнату. Обратная пересылка Matrix → VK пока не подключена.


Matrix relay управляется тем же binding в vkomander:
`matrix relay CONTACT_ID [on|off]`, `matrix relays [on|off]`.
`relay` без флага переключает правило, `relays` без флага показывает правила аккаунта.
Успешный `matrix send` включает relay комнаты и сообщает результат; глобальный
переключатель сохраняет своё состояние. Если relay выключен глобально, бот подсказывает
`matrix relays on`. Для Matrix → VK обновите также my-matrix и vkomander и примените
`vkomander/migrations/20261122-matrix-relay.sql`; `TOKEN` vkomander должен совпадать
с `VKOMANDER_TOKEN` my-matrix. Вложения пока передаются текстовым описанием.


Непрочитанные сообщения:

```text
unread [поиск]
telethon unread [поиск]
matrix unread [поиск]
```

`unread` объединяет Telegram и Matrix из binding текущих VK-пользователя и
сообщества. Команды с префиксом показывают отдельный мессенджер.
Строка: `[contact_id] название — число`; contact_id — ID vkomander, название —
первые 24 Unicode-символа и `…`, если оно длиннее. Порядок — количество по убыванию,
при равенстве — ID по возрастанию. Пустые/прочитанные диалоги не показываются.
Недостающие контакты автоматически добавляются в vkomander; известные ID и имена
сохраняются. Команды не отмечают сообщения прочитанными.
При ошибке одного сервиса видны данные второго и отдельная ошибка.
Если Matrix ещё восстанавливает счётчики, бот предлагает повторить команду позже.
Длинная сводка разбивается на несколько сообщений VK без потери строк.
Для запуска обновите vk-beehive-bot, vkomander, my-matrix и my-telethon.
Новых настроек и миграций для unread нет.


Фильтр unread выполняется в vkomander по полному имени контакта без учёта
регистра, до сокращения названия до 24 символов. Примеры: `unread поддержка`,
`telethon unread рабочий канал`, `matrix unread "Комната поддержки"`.
Несколько слов образуют одну подстроку; кавычки необязательны.
Без фильтра или с пустой строкой выводится вся сводка. Минимальной длины нет;
максимум — 256 символов/1024 байта. `%` и `_` считаются буквальными символами.
Поиск не выполняется в боте и не передаётся сервисам Telegram/Matrix.
Для этого изменения достаточно обновить VK-бота и vkomander.
