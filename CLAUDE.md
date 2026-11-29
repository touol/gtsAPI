# gtsAPI — REST API фреймворк для MODX

## Роль

Ядро gtsERP. Предоставляет REST API для всех компонентов системы. Перехватывает запросы к `/<gtsapi_api_path>/*` (по умолчанию `/gtsapi/*`, до 2.0.0 — `/api/*`) и маршрутизирует к нужному контроллеру.

**Путь API — настройка `gtsapi_api_path`.** Плагин выводит его на страницу: `window.gtsapi_api_path = "/gtsapi/"`. В JS адреса строить только через PVTables `apiUrl('Таблица')` (или `apiCtor`), `/api/` не писать. Из PHP — `$gtsAPI->apiPath()`; внутренний вызов `route(['', 'api', 'Таблица'], ...)` первый сегмент не проверяет. Внешнее приложение (знает только адрес сайта) спрашивает путь: `GET <сайт>/?gtsapi_api_path` → `{"api_path":"/gtsapi/"}`; ответ не JSON — сайт на gtsAPI < 2.0.0, путь `/api/`.

## Архитектура

### Маршрутизация

```
/gtsapi/{tableName}/{id} → Plugin (OnHandleRequest) → gtsAPI::route() → Controller
```

1. Plugin `elements/plugins/gtsapi.php` перехватывает `/<gtsapi_api_path>/*`
2. `gtsAPI::route()` ищет `gtsAPITable` или `gtsAPIRule` по имени
3. Выбирает контроллер по типу таблицы

### Контроллеры (`core/components/gtsapi/api_controllers/`)

| Контроллер | Тип | Назначение |
|-----------|-----|-----------|
| `tableAPIController` | 1 | Стандартные таблицы (CRUD) |
| `jsonTableAPIController` | 2 | JSON-таблицы (данные в JSON-поле) |
| `treeAPIController` | 3 | Иерархические структуры |
| `defaultAPIController` | — | Кастомные endpoints (gtsAPIRule) |
| `packageAPIController` | — | Управление пакетами (деплой) |

### Трейты (`tableAPIController`)

- `TableCrudTrait` — CREATE, READ, UPDATE, DELETE
- `TableFieldsTrait` — управление полями
- `TableAutocompleteTrait` — автодополнение
- `TableFilterTrait` — фильтрация и поиск
- `TableExportTrait` — экспорт, печать
- `TableTriggerTrait` — триггеры событий
- `TableTreeTrait` — древовидные структуры
- `TableUtilsTrait` — утилиты

## Ключевые файлы

- `core/components/gtsapi/model/gtsapi.class.php` — главный класс
- `core/components/gtsapi/api_controllers/` — контроллеры
- `elements/plugins/gtsapi.php` — MODX plugin
- `assets/components/gtsapi/action.php` — фронтенд action handler
- `assets/components/gtsapi/js/web/pvtables/pvtables.js` — собранный PVTables

## Модели xPDO

- `gtsAPITable` — определения таблиц API
- `gtsAPIRule` — кастомные API endpoints
- `gtsAPIAction` — действия для rules
- `gtsAPIPackage` — пакеты компонентов
- `gtsAPIField` — определения полей
- `gtsAPIToken` — JWT токены
- `gtsAPIFile` — файлы
- `gtsAPISelect` — варианты выбора

## Аутентификация

- JWT через `Authorization: Bearer {token}`
- `gtsAPI::auth_from_token()` — валидация
- Настройка доступа: `authenticated`, `groups`, `permissions` в gtsAPITable

## REST API

```
GET    /gtsapi/{table}        → read (список)
GET    /gtsapi/{table}/{id}   → get (одна запись)
PUT    /gtsapi/{table}        → create
POST   /gtsapi/{table}/{id}   → update
DELETE /gtsapi/{table}        → delete
```

## Справочные данные пакета (data.js)

`_build/configs/data.js` → `data.json` → резолвер `resolvers/data.php` при установке **и при каждом
обновлении** пакета. По умолчанию строка ищется по `key` и перезаписывается. Флаги таблицы:

| Флаг | Что делает |
|---|---|
| `update: false` | строка только создаётся, если её нет; существующую не трогает |
| `install_only: true` (с 1.2.5) | таблица целиком только при первой установке, при обновлении пропускается. Действует и для `type: 'link'` |

`install_only` — для стартовых настроек, которые владелец сайта потом меняет сам. Пример: gtsStore
включает способ оплаты «Подтверждение вручную» и выключает «Оплату при получении» в MiniShop3.
Без флага каждое обновление gtsStore включало ручное подтверждение обратно.

```js
export default {
    minishop3: {
        'MiniShop3\\Model\\msPayment': {
            install_only: true,
            key: 'name',
            rows: [{ name: 'ms3_payment_cash', active: 0 }],
        },
    },
}
```

Резолвер копируется в каждый собранный пакет, поэтому флаг работает там, где пакет собран на gtsAPI 1.2.5+,
даже если у покупателя gtsAPI старее.

## Динамические поля (gtsAPIField)

Доп. поля, которые пакет привозит в `_build/configs/data.js` или которые заводят руками
в админке gtsAPI («Допполя»). `AddFields::updateFields()` приводит колонки таблиц
в соответствие со справочником.

Применяются **при установке пакета** — резолвер `resolvers/data.php`. Руками добивать не надо.

⚠️ **Синхронизация ничего не удаляет.** `updateFields()` считает лишней любую колонку,
которой нет ни в схеме компонента, ни в справочнике, и проходит по **всем** таблицам
с `add_base=1` — не только по устанавливаемому пакету. Раньше из-за этого колонка,
заведённая когда-то руками мимо схемы, уезжала при установке любого пакета.

Снос вынесен в отдельную команду: кнопка **«Снести колонки удалённых полей»** на вкладке
«Допполя» → `gtsapi/clean_fields` (`gtsAPI::clean_fields`). Она показывает, что именно снесла.
Программно — `updateFields(true)`.

`ALTER` выполняется только при реальном расхождении колонки с описанием поля
(`sameDefinition()`, сверка по `SHOW FULL COLUMNS`): раньше он гнался по каждому полю всегда,
и пустая синхронизация стоила 35 секунд перестроек таблиц.

## Документация

- `core/components/gtsapi/docs/gtsapi_rule_trigger.md` — триггеры
- `core/components/gtsapi/docs/vue_ssr_guide.md` — SSR
- `core/components/gtsapi/docs/gtsAPIGallery_guide.md` — галерея
- `prompts/use_gtsapipackages.md` — гайд по gtsapipackages
- `prompts/use_group_gtsapipackages.md` — группировка данных
