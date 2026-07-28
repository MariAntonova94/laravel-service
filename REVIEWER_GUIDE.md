# Инструкция для проверки Laravel Notification Service

Репозиторий: `MariAntonova94/laravel-service`

## Что требуется

- Git
- Docker Desktop или Docker Engine
- Docker Compose v2
- свободный локальный порт `8080`

Локальные PHP, Composer, PostgreSQL и Redis не требуются: всё запускается в Docker.

---

## 1. Быстрый запуск

### Linux / macOS

```bash
git clone https://github.com/MariAntonova94/laravel-service.git
cd laravel-service

chmod +x scripts/setup-env.sh scripts/verify.sh
./scripts/setup-env.sh

docker compose up -d --build
docker compose exec -T app php artisan db:seed --force
docker compose ps
```

### Windows PowerShell

```powershell
git clone https://github.com/MariAntonova94/laravel-service.git
Set-Location .\laravel-service

powershell.exe `
    -NoProfile `
    -ExecutionPolicy Bypass `
    -File .\scripts\setup-env.ps1

docker compose up -d --build
docker compose exec -T app php artisan db:seed --force
docker compose ps
```

Ожидаемый результат: сервисы `app`, `nginx`, `queue`, `scheduler`, `db` и `redis` имеют состояние `running`, а сервисы с healthcheck — `healthy`.

Проверка HTTP:

```bash
curl --fail http://127.0.0.1:8080/up
```

Windows PowerShell:

```powershell
Invoke-RestMethod http://127.0.0.1:8080/up
```

---

## 2. Полная автоматическая проверка

### Linux / macOS

```bash
./scripts/verify.sh
```

Скрипт:

1. проверяет Docker Compose;
2. собирает и запускает весь стек;
3. ждёт доступности API;
4. запускает Pint, PHPStan, PHPUnit и Composer Audit;
5. пересоздаёт базу и выполняет seed;
6. завершает работу строкой:

```text
Verification completed successfully.
```

### Проверки по отдельности

```bash
docker compose exec -T app vendor/bin/pint --test
docker compose exec -T app vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec -T app vendor/bin/phpunit --configuration phpunit.xml
docker compose exec -T app composer audit --locked
```

---

## 3. Ручная проверка API в Windows PowerShell

После запуска и seed получаем идентификатор демонстрационного пользователя без предположения, что он равен `1`:

```powershell
$Api = "http://127.0.0.1:8080/api"

$UserId = docker compose exec -T app `
    php artisan tinker `
    --execute="echo App\Models\User::where('email', 'demo@example.com')->value('id');"

$UserId = ($UserId | Select-Object -Last 1).Trim()

if ($UserId -notmatch '^[0-9]+$') {
    throw "Demo user ID was not resolved."
}

"USER_ID=$UserId"
```

### 3.1 Создать уведомление

```powershell
$Created = Invoke-RestMethod `
    -Method Post `
    -Uri "$Api/notifications" `
    -ContentType "application/json" `
    -Body (@{
        user_id = [int]$UserId
        message = "Reviewer delivery test"
        channel = "email"
    } | ConvertTo-Json)

$Created | ConvertTo-Json -Depth 10

$NotificationId = $Created.data.id
"NOTIFICATION_ID=$NotificationId"
```

Ожидается HTTP `202 Accepted`, а начальный статус — `processing`.

### 3.2 Немедленно опубликовать outbox

Планировщик делает это автоматически раз в минуту. Для быстрой ручной проверки:

```powershell
docker compose exec -T app `
    php artisan notifications:publish-outbox --limit=100

Start-Sleep -Seconds 3
```

### 3.3 Получить итоговый статус

```powershell
$Notification = Invoke-RestMethod `
    -Method Get `
    -Uri "$Api/notifications/$NotificationId"

$Notification | ConvertTo-Json -Depth 10
```

Ожидается:

```text
status = sent
attempts_count >= 1
sent_at заполнен
```

### 3.4 Проверить историю и фильтры

```powershell
$History = Invoke-RestMethod `
    -Method Get `
    -Uri "$Api/users/$UserId/notifications?status=sent&channel=email&per_page=20"

$History | ConvertTo-Json -Depth 10
```

В `data` должно присутствовать созданное уведомление.

### 3.5 Проверить FormRequest-валидацию

```powershell
try {
    Invoke-WebRequest `
        -Method Post `
        -Uri "$Api/notifications" `
        -ContentType "application/json" `
        -Body (@{
            user_id = [int]$UserId
            message = ""
            channel = "unknown"
        } | ConvertTo-Json) `
        -ErrorAction Stop
}
catch {
    "EXPECTED_VALIDATION_STATUS=$([int]$_.Exception.Response.StatusCode)"
}
```

Ожидается:

```text
EXPECTED_VALIDATION_STATUS=422
```

---

## 4. Ручная проверка CSV-отчёта

### 4.1 Запросить отчёт

```powershell
$Today = Get-Date -Format "yyyy-MM-dd"

$CreatedReport = Invoke-RestMethod `
    -Method Post `
    -Uri "$Api/users/$UserId/notification-reports" `
    -ContentType "application/json" `
    -Body (@{
        date_from = $Today
        date_to = $Today
    } | ConvertTo-Json)

$CreatedReport | ConvertTo-Json -Depth 10

$ReportId = $CreatedReport.data.id
"REPORT_ID=$ReportId"
```

### 4.2 Немедленно опубликовать outbox и дождаться job

```powershell
docker compose exec -T app `
    php artisan notifications:publish-outbox --limit=100

Start-Sleep -Seconds 3
```

### 4.3 Проверить статус отчёта

```powershell
$Report = Invoke-RestMethod `
    -Method Get `
    -Uri "$Api/notification-reports/$ReportId"

$Report | ConvertTo-Json -Depth 10
```

Ожидается:

```text
status = ready
download_url заполнен
completed_at заполнен
```

### 4.4 Скачать CSV

```powershell
$Output = Join-Path $PWD "review-report.csv"

Invoke-WebRequest `
    -Uri "$Api/notification-reports/$ReportId/download" `
    -OutFile $Output

Get-Content -LiteralPath $Output
```

CSV должен содержать заголовок:

```text
channel,total_count,error_count
```

и строки для зарегистрированных каналов `email` и `telegram`.

---

## 5. Что проверить в архитектуре

- `POST /api/notifications` создаёт уведомление и outbox-событие в одной транзакции.
- `notifications:publish-outbox` публикует задания в Redis.
- `queue` обрабатывает отправку через общий интерфейс канала.
- Email и Telegram реализованы как заменяемые заглушки.
- Каждая попытка фиксируется в `notification_attempts`.
- Jobs используют retry/backoff и защиту от параллельной обработки.
- История поддерживает фильтры `status` и `channel`.
- CSV-отчёт создаётся асинхронно через отдельный queued job.
- PostgreSQL и Redis не публикуют host-порты.
- Nginx доступен только на `127.0.0.1:8080`.
- `.env` и секреты не хранятся в Git.

Полная схема API находится в `docs/openapi.yaml`.

---

## 6. Логи и диагностика

```bash
docker compose ps
docker compose logs --tail=200 app
docker compose logs --tail=200 queue
docker compose logs --tail=200 scheduler
docker compose logs --tail=200 nginx
```

Проверить маршруты:

```bash
docker compose exec -T app php artisan route:list --path=api
```

Проверить последние failed jobs:

```bash
docker compose exec -T app php artisan queue:failed
```

---

## 7. Остановка и очистка

Остановить контейнеры, сохранив данные:

```bash
docker compose down --remove-orphans
```

Полностью удалить контейнеры и локальные volumes проекта:

```bash
docker compose down -v --remove-orphans
```

Последняя команда удаляет локальную тестовую базу, Redis AOF и созданные отчёты.
