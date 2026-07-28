# Laravel Notification Service

Небольшой REST-сервис уведомлений на Laravel. Он принимает уведомления, надёжно ставит их в очередь, выполняет отправку через расширяемые каналы `email` и `telegram`, хранит историю попыток и асинхронно формирует CSV-отчёты.

**Проверяющим:** пошаговая инструкция по запуску и ручной проверке находится в [`REVIEWER_GUIDE.md`](REVIEWER_GUIDE.md).

## Соответствие тестовому заданию

| Требование | Реализация |
|---|---|
| Laravel 11+, PHP 8.1+ | Laravel 12, PHP 8.3. Laravel 11+ фактически требует PHP 8.2+ |
| PostgreSQL или MySQL | PostgreSQL 16 |
| Полный Docker Compose | PHP-FPM, Nginx, PostgreSQL, Redis, queue worker, scheduler |
| FormRequest | Все входящие запросы валидируются отдельными FormRequest-классами |
| Email и Telegram | Заглушки за общим `NotificationChannel`-интерфейсом |
| Новый канал без изменения существующего sender-кода | Registry + DI-контейнер + конфигурация каналов |
| Гарантия доставки | Transactional Outbox, персистентная Redis AOF-очередь, retry/backoff, failed jobs |
| История и фильтры | Фильтры `status`, `channel`, пагинация |
| Отчёт | Асинхронный CSV, статусы `processing/ready/error`, безопасная временная запись |
| Unit и feature tests | API, состояния, очередь, ошибки, outbox, отчёты, registry |
| PHPStan 5+ | Larastan/PHPStan level 5, без baseline |
| Code style | Laravel Pint |
| README | Запуск, архитектура, ограничения и production-улучшения |

## Стек

- PHP 8.3
- Laravel 12
- PostgreSQL 16
- Redis 7 с AOF
- Nginx
- Docker Compose
- PHPUnit 11
- Larastan / PHPStan level 5
- Laravel Pint

## Быстрый запуск

### Linux/macOS

```bash
git clone <repository-url>
cd laravel-service
chmod +x scripts/setup-env.sh scripts/verify.sh
./scripts/setup-env.sh
docker compose up -d --build
docker compose exec app php artisan db:seed --force
```

### Windows PowerShell

```powershell
git clone <repository-url>
Set-Location .\laravel-service
.\scripts\setup-env.ps1
docker compose up -d --build
docker compose exec app php artisan db:seed --force
```

Скрипты создают локальный `.env` и криптографически случайные значения `APP_KEY`, `DB_PASSWORD` и `REDIS_PASSWORD`. Файл `.env` исключён из Git.

API доступно только с текущего компьютера:

```text
http://127.0.0.1:8080/api
```

Проверить контейнеры:

```bash
docker compose ps
docker compose logs --tail=200
```

Остановить:

```bash
docker compose down --remove-orphans
```

Удалить контейнеры и все локальные данные проекта:

```bash
docker compose down -v --remove-orphans
```

## API

### Создать уведомление

```bash
curl -X POST http://127.0.0.1:8080/api/notifications \
  -H "Content-Type: application/json" \
  -d '{
    "user_id": 1,
    "message": "Ваш заказ готов",
    "channel": "email"
  }'
```

Ответ: `202 Accepted`; начальный статус — `processing`.

### Получить статус

```bash
curl http://127.0.0.1:8080/api/notifications/{notification-uuid}
```

### История пользователя

```bash
curl "http://127.0.0.1:8080/api/users/1/notifications?status=sent&channel=email&per_page=20"
```

### Запросить отчёт

```bash
curl -X POST http://127.0.0.1:8080/api/users/1/notification-reports \
  -H "Content-Type: application/json" \
  -d '{
    "date_from": "2026-07-01",
    "date_to": "2026-07-31"
  }'
```

### Статус и скачивание отчёта

```bash
curl http://127.0.0.1:8080/api/notification-reports/{report-uuid}
curl -OJ http://127.0.0.1:8080/api/notification-reports/{report-uuid}/download
```

Полное описание: [`docs/openapi.yaml`](docs/openapi.yaml).

## Архитектура

```mermaid
flowchart LR
    Client --> API[REST API + FormRequest]
    API --> TX[(PostgreSQL transaction)]
    TX --> Entity[Notification / Report]
    TX --> Outbox[outbox_messages]
    Scheduler --> Publisher[OutboxPublisher]
    Publisher --> Queue[(Redis AOF queue)]
    Queue --> NotificationJob[SendNotificationJob]
    Queue --> ReportJob[GenerateNotificationReportJob]
    NotificationJob --> Registry[Channel registry]
    Registry --> Email[Email stub]
    Registry --> Telegram[Telegram stub]
    NotificationJob --> Attempts[notification_attempts]
    ReportJob --> CSV[Private CSV storage]
```

### Transactional Outbox

Уведомление или заявка на отчёт и соответствующая запись `outbox_messages` создаются в одной транзакции PostgreSQL. Если транзакция откатывается, не сохраняется ни сущность, ни событие.

Планировщик публикует необработанные события в очередь. Запись outbox получает `published_at` только после принятия задания очередью. При сбое публикации сохраняются `attempts_count`, `last_error` и время следующей попытки.

Если процесс завершится между публикацией задания и фиксацией `published_at`, событие может быть опубликовано повторно. Поэтому система реализует **at-least-once processing**. Jobs проверяют конечный статус, используют блокировку `WithoutOverlapping`, а изменения состояния защищены транзакциями и блокировками строк.

Физическую exactly-once-доставку внешний провайдер может гарантировать только при поддержке provider-side idempotency key.

### Retry и ошибки

Отправка выполняется до трёх раз:

```text
10 секунд → 60 секунд → 300 секунд
```

Каждая попытка записывается в `notification_attempts`. После исчерпания попыток Laravel вызывает `failed()`, и уведомление переходит в `error`. Внутренняя ошибка сохраняется в базе, но не возвращается наружу через API.

### Расширение каналов

Новый канал должен реализовать:

```php
NotificationChannel::send(Notification $notification): ChannelResult
```

После этого класс регистрируется в `config/notifications.php`. Контроллер, job и registry изменять не требуется.

### Отчёты

Отчёт формируется отдельным queued job. Файл сначала полностью записывается как `.tmp`, затем атомарно перемещается в `.csv`. Статус `ready` устанавливается только после успешного перемещения. При ошибке временный файл удаляется, job повторяется, а после последней неудачи статус становится `error`.

## Безопасность

- наружу опубликован только Nginx на `127.0.0.1`;
- PostgreSQL и Redis находятся во внутренней Docker-сети без host-портов;
- Redis использует обязательный случайный пароль и AOF;
- реальные секреты не хранятся в репозитории;
- приложение запускается от `www-data`, Nginx — от `nginx`;
- контейнеры используют `no-new-privileges`, `cap_drop: ALL` и read-only root filesystem;
- внутренние exception messages не выдаются клиенту;
- API ограничено rate limit 60 запросов в минуту на IP;
- отсутствуют Docker socket mounts и доступ к домашней папке/системному диску.

Аутентификация не входила в исходное задание. Поэтому Docker по умолчанию ограничивает доступ локальным компьютером. Перед публикацией сервиса в интернет нужно добавить Laravel Sanctum/OAuth 2.0 и правила доступа к данным конкретного пользователя.

Дополнительная политика: [`SECURITY.md`](SECURITY.md).

## Проверка качества

Внутри работающего стека:

```bash
docker compose exec app composer quality
```

Отдельные проверки:

```bash
docker compose exec app vendor/bin/pint --test
docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec app php artisan test
docker compose exec app composer audit --locked
```

Полная локальная проверка со сборкой:

```bash
./scripts/verify.sh
```

GitHub Actions выполняет:

1. `composer validate`;
2. `composer audit`;
3. Pint;
4. PHPStan level 5;
5. тесты на SQLite;
6. полный набор тестов на PostgreSQL 16;
7. Docker build и запуск всего стека;
8. smoke-test создания/доставки уведомления;
9. smoke-test генерации и скачивания CSV.

## Покрытые сценарии

- создание уведомления и FormRequest-валидация;
- получение статуса и пагинированной истории;
- фильтрация по статусу и каналу;
- transactional outbox и защита от повторной публикации;
- успешная отправка и история попыток;
- исключение канала, retry policy и финальный `error`;
- запрет некорректных переходов статусов;
- запрос, генерация, статус и скачивание отчёта;
- удаление частичного файла при ошибке;
- отсутствие внутренних ошибок в публичном JSON;
- channel registry и неизвестный канал.

## Что улучшить для production

- аутентификация и object-level authorization;
- idempotency key для `POST /notifications` и ключ провайдера;
- реальные email/Telegram adapters;
- Laravel Horizon и мониторинг очередей;
- Prometheus/OpenTelemetry, централизованные логи и Sentry;
- object storage для отчётов и политика их удаления;
- dead-letter workflow и административный retry API;
- ротация секретов через Vault/KMS;
- TLS termination, WAF и deployment-specific rate limits;
- correlation ID и распределённая трассировка.
