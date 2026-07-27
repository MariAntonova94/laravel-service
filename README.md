# Laravel Notification Service

REST API для асинхронной доставки уведомлений через `email` и `telegram`.
Отправка реализована заглушками, но архитектура позволяет добавлять новые
каналы без изменения существующего sender/job-кода.

## Стек

- PHP 8.3
- Laravel 12
- PostgreSQL 16
- Redis 7
- Nginx
- Docker Compose
- PHPUnit
- Larastan / PHPStan level 5
- Laravel Pint

Laravel 12 выбран потому, что требование допускает Laravel 11+, а версия 12
остаётся поддерживаемой и требует PHP 8.2+. Указанное в задании сочетание
Laravel 11+ и PHP 8.1 невозможно: Laravel 11 и 12 требуют минимум PHP 8.2.

## Быстрый запуск

Требуются Docker и Docker Compose.

```bash
git clone <repository-url>
cd laravel-service
cp .env.example .env
# APP_KEY в примере предназначен только для локальной разработки.
docker compose up -d --build
docker compose exec app php artisan db:seed --force
```

API будет доступно по адресу:

```text
http://localhost:8080/api
```

Проверка контейнеров:

```bash
docker compose ps
docker compose logs -f --tail=200
```

Остановка:

```bash
docker compose down
```

Полное удаление контейнеров и локальных томов:

```bash
docker compose down -v --remove-orphans
```

## Основные API-методы

### Создать уведомление

```bash
curl -X POST http://localhost:8080/api/notifications \
  -H "Content-Type: application/json" \
  -d '{
    "user_id": 1,
    "message": "Ваш заказ готов",
    "channel": "email"
  }'
```

Ответ: `202 Accepted`, первоначальный статус — `processing`.

### Получить уведомление

```bash
curl http://localhost:8080/api/notifications/{notification-uuid}
```

### История пользователя

```bash
curl "http://localhost:8080/api/users/1/notifications?status=sent&channel=email&per_page=20"
```

### Запросить отчёт

```bash
curl -X POST http://localhost:8080/api/users/1/notification-reports \
  -H "Content-Type: application/json" \
  -d '{
    "date_from": "2026-07-01",
    "date_to": "2026-07-31"
  }'
```

### Проверить статус отчёта

```bash
curl http://localhost:8080/api/notification-reports/{report-uuid}
```

### Скачать готовый отчёт

```bash
curl -OJ http://localhost:8080/api/notification-reports/{report-uuid}/download
```

Полная спецификация API находится в [`docs/openapi.yaml`](docs/openapi.yaml).

## Архитектура

```mermaid
flowchart LR
    Client --> API[REST API + FormRequest]
    API --> TX[(PostgreSQL transaction)]
    TX --> N[notifications]
    TX --> O[outbox_messages]
    Scheduler --> Publisher[Outbox publisher]
    Publisher --> Redis[(Redis queue)]
    Redis --> Job[SendNotificationJob]
    Job --> Registry[Channel registry]
    Registry --> Email[EmailChannel stub]
    Registry --> Telegram[TelegramChannel stub]
    Job --> Attempts[notification_attempts]
    Job --> N
```

### Почему используется Transactional Outbox

Создание `notifications`/`notification_reports` и соответствующей записи
`outbox_messages` выполняется в одной транзакции. Поэтому невозможно сохранить
задачу и потерять сам факт необходимости поставить её в очередь.

Планировщик раз в минуту читает неопубликованные outbox-записи и ставит задания
в Redis. Outbox помечается опубликованным только после успешного помещения
задания в очередь.

Если процесс упадёт после помещения задания в Redis, но до фиксации
`published_at`, задание может быть поставлено повторно. Это ожидаемое
поведение модели **at-least-once**. `SendNotificationJob` идемпотентен:
уведомление со статусом `sent` повторно не отправляется, а middleware
`WithoutOverlapping` не позволяет одновременно обрабатывать один ID.

### Повторные попытки

`SendNotificationJob` выполняет до трёх попыток с задержками:

```text
10 секунд → 60 секунд → 300 секунд
```

Каждая попытка фиксируется в `notification_attempts`. После исчерпания попыток
метод `failed()` переводит уведомление в `error` и сохраняет последнюю ошибку.

Система гарантирует **at-least-once processing**, но не заявляет физическую
`exactly-once` доставку во внешний провайдер. Для exactly-once необходима
поддержка idempotency key на стороне конкретного email/Telegram-провайдера.

### Расширение каналов

Каналы реализуют интерфейс:

```php
NotificationChannel::send(Notification $notification): ChannelResult
```

Чтобы добавить `sms`:

1. создать `SmsChannel`, реализующий `NotificationChannel`;
2. добавить класс в `config/notifications.php`.

`SendNotificationJob`, контроллеры и registry изменять не нужно.

### Отчёты

Отчёт создаётся отдельным queued job и сохраняется в CSV. Сначала данные
пишутся в файл `.tmp`, затем файл атомарно перемещается в итоговый `.csv`.
Статус `ready` устанавливается только после успешного перемещения.

Если генерация падает:

- временный файл удаляется;
- job повторяется;
- после последней неудачи отчёт получает статус `error`;
- текст ошибки сохраняется в базе.

## Структура данных

Основные таблицы:

- `notifications` — состояние уведомления;
- `notification_attempts` — история попыток;
- `outbox_messages` — надёжная публикация заданий отправки и отчётов;
- `notification_reports` — состояние и путь к отчёту;
- `failed_jobs` — окончательно упавшие Laravel jobs.

## Проверки качества

Все проверки одной командой:

```bash
docker compose exec app composer quality
```

Или отдельно:

```bash
docker compose exec app vendor/bin/pint --test
docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec app php artisan test
```

PHPStan настроен на уровень 5 без baseline.

## Тесты

Покрыты основные сценарии:

- создание уведомления;
- FormRequest-валидация;
- получение статуса;
- фильтрация истории;
- публикация transactional outbox;
- успешная отправка;
- сохранение ошибки попытки;
- переход в финальный статус `error`;
- генерация и скачивание CSV;
- ошибка генерации отчёта;
- registry каналов;
- недопустимый переход состояния.

## CI

GitHub Actions запускает:

1. `composer validate --strict`;
2. миграции на PostgreSQL 16;
3. Pint;
4. PHPStan level 5;
5. PHPUnit.

## Что улучшить для production

- аутентификация и авторизация API;
- request idempotency key для `POST /notifications`;
- реальные email/Telegram adapters;
- provider-side idempotency keys;
- Redis Horizon и мониторинг очередей;
- метрики Prometheus и алерты;
- Sentry или аналог для ошибок;
- rate limiting;
- шифрование чувствительных данных;
- S3-compatible storage для отчётов;
- политика удаления старых отчётов и attempts;
- dead-letter queue и административный retry API;
- трассировка correlation ID;
- разделение read/write моделей при существенном росте нагрузки.

## Лицензия

MIT.
