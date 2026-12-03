# Использование ИИ-ассистентов (AI_USAGE.md)

## Применявшиеся инструменты и области использования

При разработке проекта использовался ИИ-ассистент **Antigravity (Gemini)**:
- проектирование нормализованной схемы БД, миграций с индексами и внешними ключами `ON DELETE`;
- генерация базовых шаблонов Blade, форм, сервисных классов (`PollService`, `PollSubmissionService`, `PollStatisticsService`, `PollExportService`, `ShortLinkService`, `AuditService`) и контроллеров;
- написание набора PHPUnit feature-тестов и проверка граничных условий;
- генерация скрипта визуализации ERD-схемы (`ERD_scheme.png`) и оформление документации.

Весь сгенерированный код проверялся, запускался на реальной БД MySQL 8.4 (OSPanel) и отлаживался через автоматизированные тесты и профилирование запросов.

---

## Примеры ошибок в сгенерированном коде, найденных и исправленных в ходе разработки

### 1. Отсутствие трейта `AuthorizesRequests` в базовом контроллере Laravel 12
- **Как проявилось**: при первом запуске feature-тестов маршруты админ-панели (`/admin/polls`, `/admin/categories`, `/admin/polls/{id}/links` и др.) возвращали статус `500` с ошибкой `Call to undefined method App\Http\Controllers\Admin\PollController::authorize()`.
- **Причина**: в шаблоне Laravel 12 файл `app/Http/Controllers/Controller.php` по умолчанию пустой и больше не подключает `AuthorizesRequests` (в отличие от более старых версий Laravel).
- **Исправление**: подключён `Illuminate\Foundation\Auth\Access\AuthorizesRequests` в `app/Http/Controllers/Controller.php`, после чего все вызовы `$this->authorize(...)` и проверки Policy заработали корректно (включая возврат `403` для аналитика).

### 2. Потеря идентификаторов вопросов и вариантов (`id`) при валидации редактирования опроса
- **Как проявилось**: тест `PollManagementTest::test_poll_with_responses_allows_text_edits_but_blocks_category_and_reorder` упал с ошибкой `InvalidArgumentException: Cannot modify questions after responses have been collected` даже при легитимном редактировании текста вопроса.
- **Причина**: в `StorePollRequest::rules()` были описаны правила для `questions.*.text`, `questions.*.type` и т. д., но отсутствовали правила для `questions.*.id` и `questions.*.options.*.id`. В результате `$request->validated()` отфильтровывал переданные ID, и `PollService::updatePoll()` получал `id = 0`.
- **Исправление**: добавлены правила `'questions.*.id' => ['nullable', 'integer']` и `'questions.*.options.*.id' => ['nullable', 'integer']` в `app/Http/Requests/Admin/StorePollRequest.php`.

### 3. Несовместимость `create(['created_at' => ...])` с `$fillable` и пересылка cookie в Feature-тестах
- **Как проявилось**: при тестировании фильтрации по часовому поясу `Asia/Novosibirsk` в `ResponsesAndCsvTest` тестовая запись получала текущее время вместо `2026-05-10 19:00:00 UTC`, а в `PollSubmissionTest` повторные `GET`-запросы в рамках одного теста не передавали ранее установленные cookie (`poll_visited_*`, `poll_completed_*`, `poll_visitor_key`), из-за чего счётчик переходов инкрементировался повторно.
- **Причина**: Eloquent `create()` игнорирует поля, не указанные в `$fillable` (`created_at`), а HTTP-клиент `TestCase` в Laravel не хранит cookie-jar между отдельными вызовами `$this->get()` автоматически.
- **Исправление**: в тесте использован `forceCreate()` для точной фиксации UTC-метки времени, а cookie из ответа явно извлекались через `$response->getCookie(..., false)` и передавались в последующие запросы через `withUnencryptedCookie(...)`.

### 4. Наложение текста в сгенерированной схеме `ERD_scheme.png`
- **Как проявилось**: при визуальной проверке первого варианта `ERD_scheme.png` длинные имена полей (`created_at / updated_at / deleted_at`, `last_used_at / revoked_at`) наезжали на правую колонку с типами данных.
- **Причина**: фиксированное смещение `$x + $w - 150` не учитывало ширину строки типа и длину имени поля.
- **Исправление**: в скрипте генерации добавлен расчёт ширины текста через `imagettfbbox()`, типы выровнены по правому краю карточки, а ширина карточек увеличена. Повторная визуальная проверка подтвердила отсутствие наложений.
