# RSG:pos on Laravel — project prompt

Nov 20, 2026 · @Retail Service Group

## How to use this prompt

Give this whole doc to Claude Code (or a developer) as the brief for a new Laravel project. It ports the working React till (ReactPos) to Laravel + Livewire, keeping every business rule that was already agreed and tested against DALION.

Working rules for the builder:

1.  Before writing or changing any code, restate what you understood as a question and wait for a clear "yes". This applies to every step, including small follow-ups.

2.  Build in the order given in the last section. Finish and test one stage before starting the next.

3.  All DALION calls go through one service class. No controller, component or job builds an OData URL by hand.

4.  Never invent 1C field names. If a field is not listed here, ask, or read it from a real response first.

5.  Every write to 1C must be safe to repeat: the till creates the document's Ref_Key itself.

6.  User-facing text is Russian and Uzbek (switchable). Code, comments and identifiers are English.

7.  Error messages name the 1C object and say what to do (publish it, give rights, check the address).

## Product summary

RSG:pos is a cashier till for shops running DALION: Управление магазином.ПРО (1C). The cashier signs in with their 1C login, scans or picks items, takes cash or card, and every sale becomes one Документ.Счет in DALION. The Laravel app sits between the browser and 1C: it keeps a copy of the catalogue, queues sales, and is the only thing that talks to OData.

Users: cashiers on 15" POS laptops with a USB barcode scanner and a Hemi customer display; one admin who sets up tills.

Goals:

- The till keeps working when DALION is slow or down: sales are saved in Laravel and sent later.

- Selling is fast: scan, search by name, article or price, keyboard shortcuts (F9 pay).

- One Laravel install serves several tills, each with its own warehouse, firm, price category and currency.

- DALION OData is never exposed to the shop network: IIS answers OData only to localhost (the Laravel server).

Non-goals for version 1:

- Item characteristics, returns, shifts / Z-reports, fiscal printing.

- UzQR payment: the button stays, disabled, until the API is connected.

- Editing catalogue data from the till.

What carries over from ReactPos unchanged: the catalogue and price rules, the Счет write rules, customers in the "Retail" folder, held receipts, local sales with status, the error wording, RU/UZ, and the compact layout for 15" screens.

## Architecture and stack

The browser talks only to Laravel; Laravel talks to DALION OData on the same server over http://127.0.0.1/\<base\>/odata/standard.odata, and IIS refuses OData requests from any other address.

| Layer        | Choice                                                       | Notes                                                                 |
|--------------|--------------------------------------------------------------|-----------------------------------------------------------------------|
| Framework    | Laravel 12, PHP 8.3                                          | Laravel 11 is fine if the server's PHP is older                       |
| UI           | Livewire 3 + Blade + Alpine.js                               | Full-page Livewire components; Alpine for keyboard, scanner, dialogs  |
| CSS          | Tailwind CSS 4 via Vite                                      | Design tokens from the Screen designs artifact                        |
| Database     | MySQL 8 (or MariaDB 10.6+)                                   | SQLite allowed for a single-till install                              |
| Queue        | database driver, one worker run by NSSM as a Windows service | Sends sales, runs catalogue syncs                                     |
| Scheduler    | php artisan schedule:work as a second service                | Catalogue sync every 2 h, retry unsent sales every 2 min              |
| HTTP to 1C   | Laravel HTTP client (Guzzle)                                 | Basic auth per cashier, UTF-8, 15 s timeout, JSON                     |
| Web server   | IIS + PHP FastCGI on the DALION server                       | Site /pos; HTTPS with an internal certificate (needed for Web Serial) |
| Hardware     | Browser Web Serial (Hemi display), keyboard-wedge scanner    | Runs in the page; needs HTTPS or localhost                            |
| Translations | lang/ru, lang/uz JSON                                        | Switch on the login card and in settings                              |

Why Laravel owns the data: catalogue loads take minutes against OData, so they run once per till in a queued job instead of in every browser. Sales are written to MySQL first and sent by a job, so a closed receipt is never lost.

The drawing below shows who talks to whom.

<img src="./media/architecture.png" style="width:6in;height:3.875in" alt="RSG:pos on Laravel · browser, Laravel, DALION" />

RSG:pos on Laravel · browser, Laravel, DALION

Sales and catalogue loads run in the queue worker through the one gateway; the browser never holds a 1C password or calls OData.

## DALION OData integration

All calls go through App\Dalion\ODataClient (transport) and App\Dalion\DalionGateway (the queries below). Every request adds \$format=json; \$metadata is never used. These 11 objects must be in the OData composition (НастройкаOData.epf):

| OData entity                             | 1C object                                 | Use                                       |
|------------------------------------------|-------------------------------------------|-------------------------------------------|
| Catalog_Номенклатура                     | Справочник «Номенклатура»                 | Whole catalogue incl. folders (hierarchy) |
| Catalog_ЕдиницыИзмерения                 | Справочник «Единицы измерения»            | Unit name and Коэффициент                 |
| InformationRegister_Штрихкоды            | Регистр сведений «Штрихкоды»              | Barcode → item + unit                     |
| InformationRegister_ЦеныНоменклатуры     | Регистр сведений «Цены номенклатуры»      | Sale price of one price category          |
| AccumulationRegister_ОстаткиНоменклатуры | Регистр накопления «Остатки номенклатуры» | Stock of one warehouse + firm             |
| Catalog_Контрагенты                      | Справочник «Контрагенты»                  | Customers: read all, create in "Retail"   |
| Catalog_Склады                           | Справочник «Склады»                       | Till setting                              |
| Catalog_Фирмы                            | Справочник «Фирмы»                        | Till setting                              |
| Catalog_КатегорииЦен                     | Справочник «Категории цен»                | Till setting                              |
| Catalog_Валюты                           | Справочник «Валюты»                       | Till setting (сум)                        |
| Document_Счет                            | Документ «Счёт»                           | One per sale; /Post() action              |

### Reads

- **Items:** Catalog_Номенклатура?\$select=Ref_Key,Code,Description,IsFolder,Parent_Key,DeletionMark,Артикул,БазоваяЕдиницаИзмерения_Key,РазрешеноДробноеКоличество,Услуга,Архивная, paged with \$orderby=Ref_Key&\$top=1000&\$skip=N. Skip DeletionMark and Архивная.

- **Units:** Catalog_ЕдиницыИзмерения?\$select=Ref_Key,Description,Коэффициент, paged.

- **Barcodes:** InformationRegister_Штрихкоды whole; skip rows with НеИспользуется. A scan gives the item and the barcode's unit.

- **Prices:** the register is subordinate to a recorder, so use the virtual table on \_RecordType. Inner quotes are NOT doubled:

InformationRegister_ЦеныНоменклатуры_RecordType/SliceLast(Condition='КатегорияЦен_Key eq guid'\<KEY\>'')

Fallbacks, tried in order if 1C refuses the form above: \_RecordType with \$filter=КатегорияЦен_Key eq guid'\<KEY\>' and Active eq true (keep the latest Period per item); the register with the same \$filter; the register unfiltered, filtered in PHP. Remember which form worked per base (cache key dalion:\<base\>:price-query).

- **Stock:** try in order, keep the first that works, then filter in PHP by Склад_Key and Фирма_Key:

  1.  AccumulationRegister_ОстаткиНоменклатуры/Balance()?\$filter=Склад_Key eq guid'W' and Фирма_Key eq guid'F'

  2.  .../Balance(Condition='Склад_Key eq guid'W' and Фирма_Key eq guid'F'')

  3.  .../Balance() unfiltered

- **Customers:** Catalog_Контрагенты?\$select=Ref_Key,Description,IsFolder,DeletionMark,ИНН,КонтактныеТелефоны,ОсновнойДоговорКонтрагента_Key, paged. An empty GUID (00000000-…) means "no contract".

- **Setting lists** (warehouses, firms, price categories, currencies): whole catalogue, skip folders and DeletionMark, sort by name.

The Торговый зал warehouse has УчетОстатковПоЦенам = true; ignore that and keep using ОстаткиНоменклатуры.

### Writes

**New customer** — find the folder Catalog_Контрагенты?\$filter=IsFolder eq true and Description eq 'Retail' (not deleted); create it with {Description:'Retail', IsFolder:true} if missing. Then POST {Description, НаименованиеПолное, Parent_Key:\<Retail\>, ВидКонтрагента:'ЧастноеЛицо', КонтактныеТелефоны, ИНН?, ПочтовыйАдрес?}. Name and phone are required.

**Sale → Документ.Счет** (App\Dalion\InvoiceBuilder):

| Field                                                       | Value                                                                                                                                                  |
|-------------------------------------------------------------|--------------------------------------------------------------------------------------------------------------------------------------------------------|
| Ref_Key                                                     | The sale's UUID, made by Laravel when the receipt closes                                                                                               |
| Date                                                        | Close time, local, Y-m-d\TH:i:s                                                                                                                        |
| Фирма_Key, Склад_Key, КатегорияЦен_Key, ВалютаДокумента_Key | From the till's settings                                                                                                                               |
| Контрагент_Key                                              | The customer; required                                                                                                                                 |
| ДоговорКонтрагента_Key                                      | The customer's main contract, only if it has one                                                                                                       |
| ВидОперации                                                 | Счет                                                                                                                                                   |
| КурсВзаиморасчетов, КратностьВзаиморасчетов                 | 1, 1                                                                                                                                                   |
| УчитыватьНДС, СуммаВключаетНДС                              | false, false (no VAT in the document)                                                                                                                  |
| СуммаДокумента                                              | Receipt total                                                                                                                                          |
| Комментарий                                                 | RSG:pos · \<till\> · чек \<Ч-000123\> · оплата: \<Наличные/Карта\> · кассир: \<login\>                                                                 |
| Товары\[\]                                                  | LineNumber, Номенклатура_Key, ЕдиницаИзмерения_Key, Коэффициент, Количество, Цена, Сумма, ПроцентСкидки, СуммаСкидки, СтавкаНДС = БезНДС, СуммаНДС = 0 |

An edited line price is written as a discount: Цена = catalogue price, Сумма = what the customer pays, СуммаСкидки = catalogue sum − paid sum, ПроцентСкидки rounded to 2 places. A price raised above the catalogue is written as Цена = new price, no discount.

Sending one sale (idempotent):

1.  GET Document_Счет(guid'\<id\>')?\$select=Ref_Key,Number,Posted. Found → skip to step 3.

2.  POST Document_Счет. Accept any 2xx; an empty body is success — read the document back by id.

3.  If the customer has a contract and the document is not posted: POST Document_Счет(guid'\<id\>')/Post().

4.  Read back Number and Posted; store them on the sale. Status = sent (posted) or saved (no contract, left unposted).

### Errors

App\Dalion\DalionException carries the HTTP status, the entity and a Russian message built from a map of entity → 1C object name:

| 1C answer                     | Message pattern                                                       |
|-------------------------------|-----------------------------------------------------------------------|
| 401                           | ДАЛИОН не принял логин → sign the cashier out                         |
| 403                           | Нет прав на «\<object\>» — дайте права пользователю в 1С              |
| 404 / «не опубликован»        | Объект не опубликован в OData: \<object\> — добавьте в НастройкаOData |
| «лишние сегменты»             | 1С не принимает этот запрос к \<object\> → try the next fallback      |
| Not JSON / connection refused | По адресу «…» нет OData ДАЛИОН / ДАЛИОН недоступен                    |

## Database schema

Catalogue tables are a per-till copy of DALION and are rebuilt by the sync job; sales tables are Laravel's own and are never deleted by a sync. All 1C references are stored as uuid columns named \*\_ref.

| Table                              | Key columns                                                                                                                                                                                                                                                                                                                          | Notes                                                                                         |
|------------------------------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|-----------------------------------------------------------------------------------------------|
| bases                              | id, name (demo), odata_url, is_active                                                                                                                                                                                                                                                                                                | One row per DALION base. odata_url defaults to http://127.0.0.1/\<name\>/odata/standard.odata |
| tills                              | id, base_id, name, code, warehouse_ref, warehouse_name, firm_ref, price_category_ref, currency_ref, default_customer_ref, default_customer_name, payments (json: cash, card, uzqr), sync_interval_min (120), ui_scale (100), catalog_view (list/cards), hemi (json: auto_connect, volume, qr_timeout), last_sync_at, last_sync_error | Settings that were in localStorage now live here                                              |
| till_devices                       | id, till_id, token (hashed), name, last_seen_at                                                                                                                                                                                                                                                                                      | A browser is bound to a till by a cookie token set by the admin                               |
| cashiers                           | id, base_id, login_1c, display_name, password_enc, last_login_at                                                                                                                                                                                                                                                                     | password_enc = Crypt::encryptString; needed to call OData as that user from queued jobs       |
| products                           | id, till_id, ref, parent_ref, is_folder, code, name, article, base_unit_ref, fractional, is_service, price, stock                                                                                                                                                                                                                    | Index (till_id, parent_ref), fulltext (name, article)                                         |
| units                              | id, base_id, ref, name, coef                                                                                                                                                                                                                                                                                                         |                                                                                               |
| barcodes                           | id, till_id, barcode, product_ref, unit_ref                                                                                                                                                                                                                                                                                          | Unique (till_id, barcode)                                                                     |
| customers                          | id, base_id, ref, name, phone, inn, contract_ref (nullable), is_retail                                                                                                                                                                                                                                                               | Synced + created from the till                                                                |
| sales                              | id (uuid = Счет Ref_Key), till_id, cashier_id, number (Ч-000123), customer_ref, customer_name, contract_ref, payment_method (cash/card/uzqr), total, vat_included (12% part), status (pending/sent/saved/failed), dalion_number, dalion_posted, attempts, last_error, closed_at, sent_at                                             | pending = not yet in DALION                                                                   |
| sale_lines                         | id, sale_id, line_no, product_ref, name, unit_ref, unit_name, coef, qty, base_price, price, sum, discount                                                                                                                                                                                                                            |                                                                                               |
| held_receipts                      | id, till_id, cashier_id, number, customer_ref, lines (json), total, held_at                                                                                                                                                                                                                                                          | Replaces localStorage rsgpos.held                                                             |
| open_receipts                      | till_id (PK), number, customer_ref, lines (json), updated_at                                                                                                                                                                                                                                                                         | Survives a page reload or a browser crash                                                     |
| counters                           | till_id, name (receipt), value                                                                                                                                                                                                                                                                                                       | Receipt number per till, incremented in a transaction                                         |
| sync_runs                          | id, till_id, kind (catalog/sales), started_at, finished_at, ok, message, counts (json)                                                                                                                                                                                                                                               | Shown on the settings page                                                                    |
| jobs, failed_jobs, sessions, cache | Laravel defaults                                                                                                                                                                                                                                                                                                                     |                                                                                               |

Money: decimal(15,2); quantities: decimal(15,3). A new catalogue is loaded into the tables inside one transaction per till (delete + insert), so the till never sees half a catalogue.

## Authentication with the 1C login

A cashier signs in with their 1C user name and password; Laravel checks them against DALION and opens a normal session. There are no Laravel-only passwords for cashiers.

1.  Login page (no top bar): user, password, "База: demo" with Изменить, RU/UZ switch.

2.  App\Auth\DalionGuard calls GET \<odata_url\>?\$format=json with Basic auth (UTF-8), timeout 8 s.

    - 200 + JSON with value → success: upsert cashiers (login, encrypted password), Auth::login, regenerate the session.

    - 401 → "Неверный логин или пароль"; stay on the page.

    - 404 / HTML / not JSON → "По адресу «…» нет OData ДАЛИОН. Проверьте адрес."

    - Unreachable → if the cashier signed in on this till before with the same password (hash check against the stored copy), let them in offline and show the red sync strip. Otherwise refuse.

3.  Every OData call made for a cashier (sync, sale, new customer) uses that cashier's 1C login. Any 401 from 1C: mark the stored password stale, log the cashier out, show "ДАЛИОН не принял сохранённый логин. Войдите заново." on the login page.

4.  Pending sales of a logged-out cashier stay queued and are sent the next time that cashier signs in.

5.  Session lifetime: 12 hours (one shift); "Выйти" in settings ends it.

6.  Admin pages (/admin) use a separate guard: Laravel users with a password, created by php artisan pos:admin.

The password is kept only because queued jobs must call OData as the cashier. It is encrypted with APP_KEY, never logged, never sent to the browser, and deleted when the cashier presses Выйти with no pending sales.

## Screens and Livewire components

Each screen is a full-page Livewire component; dialogs are child components opened with Livewire events and shown with Alpine. The look of every screen is in the Screen designs artifact.

| Route        | Component     | What it shows                                                                                 |
|--------------|---------------|-----------------------------------------------------------------------------------------------|
| /login       | Auth\Login    | Card: logo, user, password, База + Изменить, RU/UZ, error line. No top bar                    |
| /            | Till\Screen   | Top bar + catalogue (left, ~62%) + receipt (right, ~38%) + red sync strip when needed         |
| /sales       | Sales\Index   | Today's sales with status chips; Отправить все / Отправить per row; filter by status and date |
| /settings    | Settings\Page | Cards: Касса, Синхронизация, Оплата, Дисплей Hemi, Экран, Язык                                |
| /admin/tills | Admin\Tills   | List of tills, bind a browser to a till, sync status per till                                 |

Components inside the till screen:

| Component          | Role                                                                                                                                                                                 |
|--------------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Till\Catalog       | Breadcrumb of folders, list view (default) or cards (cards 1.5× wider for long names), search by name, article, code or price digits, stock and price per row. Clicking a row adds 1 |
| Till\Receipt       | Receipt number, customer line (Выбрать / name), lines, total, "в т.ч. НДС 12%: X", buttons Отложить, Отложенные (badge), Оплата (F9)                                                 |
| Dialogs\LineEdit   | Qty (step 1 or 0.001 if fractional), price edit, catalogue price shown struck out when changed, delete line                                                                          |
| Dialogs\Payment    | Total, method tabs (Наличные, Карта, UzQR disabled), cash received + change, Enter confirms                                                                                          |
| Dialogs\Customer   | Search customers, Новый покупатель form (name\*, phone\*, ИНН, address)                                                                                                              |
| Dialogs\Held       | Held receipts with time, total, lines count; Вернуть / Удалить                                                                                                                       |
| Dialogs\BaseChange | Имя базы + Дополнительно (full address), checks the base before saving                                                                                                               |

Livewire rules that keep the till fast:

- The catalogue list is rendered server-side with pagination of 100 rows and wire:model.live.debounce.200ms on search; scanning never waits for a round trip to render the list.

- Receipt lines are kept in the component and saved to open_receipts on every change (wire:dirty indicator off).

- Barcode scanner: an Alpine listener on document collects fast keystrokes ending in Enter (\< 40 ms apart) and calls \$wire.scan(code); ordinary typing in the search box is not treated as a scan.

- Keys: F9 payment, F2 search, F4 customer, Esc closes a dialog, Enter confirms.

## Sales flow, receipts and customers

A receipt closes into a sales row in one database transaction, and a queued job sends it to DALION; the cashier never waits for 1C.

**Receipt life**

1.  No receipt is open until the first item is scanned or picked. Then the receipt gets its number (Ч-000001, per till counter) and the customer is set to the till's default customer, if any.

2.  Scanning a barcode adds the item in the barcode's unit (price × coef). Scanning the same item again adds 1 to that line.

3.  Price and quantity are edited in the line dialog. Any price can be changed; the catalogue price is kept on the line.

4.  Prices already include 12% VAT. The receipt shows "в т.ч. НДС 12%: total × 12 / 112" only on the screen; the Счет carries no VAT.

5.  Оплата (F9) needs a customer. If the till has no default customer, the cashier must pick or create one first.

6.  Confirming payment: create sales + sale_lines (status pending, id = new UUID), clear open_receipts, show "Чек закрыт", dispatch SendSaleJob, show the QR/total on the Hemi display.

**Held receipts (Отложенные)**

- Отложить moves the open receipt into held_receipts and leaves the till empty.

- Отложенные is disabled while a receipt is open (a badge shows how many are held). Вернуть makes the held receipt the open one, keeping its number.

- Held receipts belong to the till, not the cashier, and are cleared when the base or price category changes.

**Sale status**

| Status  | Meaning                                                           | Shown as                     |
|---------|-------------------------------------------------------------------|------------------------------|
| pending | In Laravel, not yet in DALION (1C down or job not run yet)        | Не синхронизирован (amber)   |
| failed  | 1C refused the document (validation, rights); retried, error kept | Ошибка + message (red)       |
| saved   | Счет written, not posted because the customer has no contract     | В ДАЛИОН, не проведён (blue) |
| sent    | Счет written and posted                                           | Проведён + 1C number (green) |

**Customers**

- The customer dialog searches synced customers by name, phone and ИНН.

- Новый покупатель is created in DALION right away (folder "Retail", ЧастноеЛицо). If 1C is down, show the error and do not create a local-only customer.

- A new customer has no contract, so their sales stay saved (unposted) until someone adds a contract in 1C.

## Sync jobs and scheduling

Catalogue sync runs every 2 hours per till and on demand; unsent sales are retried every 2 minutes. Requests to 1C go one after another — every OData call takes a 1C session.

| Job                  | Trigger                                                                                                          | What it does                                                                                                                           |
|----------------------|------------------------------------------------------------------------------------------------------------------|----------------------------------------------------------------------------------------------------------------------------------------|
| SyncCatalogJob(till) | Scheduler (till's interval, default 120 min), Синхронизировать button, first sign-in of the day, settings change | Loads items, units, barcodes, prices, stock, customers; swaps them in one transaction; writes sync_runs; uses WithoutOverlapping(till) |
| SendSaleJob(sale)    | Receipt closed, Отправить on the Sales page                                                                      | Steps 1–4 from the Счет section; on error sets last_error, attempts++, keeps pending/failed                                            |
| RetryPendingSales    | Scheduler every 2 min, and right after a successful catalogue sync                                               | Dispatches SendSaleJob for every pending/failed sale, oldest first, one at a time per till                                             |
| SyncSaleStatus       | Daily                                                                                                            | Re-reads Number/Posted of saved sales so a sale posted later in 1C turns sent                                                          |

What the cashier sees:

- Top bar: last sync time and a spinning icon while a sync runs (Livewire poll every 5 s only while a sync is running).

- Red strip above the till when: settings are incomplete ("В настройках не выбраны склад, фирма или категория цен"), the last sync failed (the 1C message), or unsent sales exist ("N продаж не отправлены → Продажи"). Each has its action link.

- Selling continues from the last good catalogue while 1C is down.

Logging: every OData request (method, entity, status, ms) to channel dalion, daily file, 14 days. Never log passwords or Authorization headers.

## Hardware

Hardware runs in the cashier's browser, not in Laravel: the scanner types into the page and the Hemi display is driven over Web Serial.

- **Barcode scanner** — USB keyboard-wedge, suffix Enter. Handled by the Alpine scanner listener (Screens section). Unknown barcode → toast "Штрихкод не найден: …" and a short beep.

- **Hemi customer display** — USB serial (CH340, 1A86:7523). Port resources/js/hemi/display.ts and transport.ts from ReactPos unchanged as an ES module loaded by Vite; expose window.hemi with connect(pick), showLine, showTotal, showQr, clear. Livewire sends events (hemi:line, hemi:total, hemi:clear) that an Alpine bridge forwards to it.

  - Settings card: port line ("Порт: USB 1A86:7523 (CH340)"), Сменить порт, Отключить, auto-connect, volume, QR timeout, diagnostics and log.

  - Web Serial works only in Chrome/Edge over HTTPS or localhost. The IIS site must have an HTTPS binding (internal CA certificate installed on each till) or the card shows "Нужен HTTPS".

- **UzQR** — not in version 1. Keep App\Payments\UzqrGateway as an interface with a NullUzqrGateway; the payment tab is visible and disabled with "UzQR API ещё не подключён". Do not use UzqrAgent. When the API arrives, the invoice id goes into the Счет comment and the QR shows in the payment dialog and on the Hemi display.

## Settings, tills and changing the base

Settings belong to the till (the tills row), so every cashier on that till sees the same warehouse, prices and display setup.

**Which till is this browser?** The admin opens /admin/tills, picks a till and presses "Привязать этот браузер"; Laravel sets a long-lived signed cookie with the till_devices token. A browser without a token sees "Этот компьютер не привязан к кассе" on the login page.

**Settings page cards**

| Card          | Fields                                                                                                                                                                                                                                              |
|---------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Касса         | Till name, signed-in user + Выйти                                                                                                                                                                                                                   |
| Синхронизация | База + Изменить; Склад, Фирма, Категория цен, Валюта (selects loaded live from 1C, Обновить списки); Покупатель по умолчанию (Выбрать); rule note "Продажа → Счёт, проводится при наличии договора"; last sync; interval; Очистить локальные данные |
| Оплата        | Наличные, Карта switches; UzQR switch disabled                                                                                                                                                                                                      |
| Дисплей Hemi  | See Hardware                                                                                                                                                                                                                                        |
| Экран         | Масштаб интерфейса 80 / 90 / 100 / 110 % (CSS zoom on the app root); catalogue view list / cards                                                                                                                                                    |
| Язык          | Русский / O‘zbekcha (stored per cashier)                                                                                                                                                                                                            |

Changing the warehouse, firm or price category clears the open and held receipts and starts a catalogue sync.

**Changing the base** (База → Изменить), same rules as in ReactPos:

1.  Blocked while the till has pending or failed sales: the button is disabled with "Есть неотправленные продажи (N). Сначала отправьте их на странице «Продажи»."

2.  The dialog takes a base name (/\<name\>/odata/standard.odata) or, under Дополнительно, a full address, and warns that everything will be reloaded and the settings chosen again.

3.  Same base → "Это та же база". Laravel checks the new address with the current cashier's login: not OData → error in the dialog, nothing changes; 401 → switch and send the cashier to the login page; OK → switch.

4.  On switch: tills.base_id changes; warehouse, firm, price category, currency and default customer are cleared; open receipt, held receipts and the till's catalogue rows are deleted; the red strip asks for the settings.

## Language, UI rules and design tokens

The Laravel till keeps the ReactPos look: light work area, dark "receipt tape" panel, RSG red only for the logo. Put these tokens in resources/css/app.css as CSS variables and map them in the Tailwind theme.

| Token                                      | Value                                                | Use                                    |
|--------------------------------------------|------------------------------------------------------|----------------------------------------|
| --paper                                    | \#eef0ea                                             | Page background                        |
| --surface                                  | \#ffffff                                             | Cards, catalogue rows, dialogs         |
| --ink / --muted                            | \#17211d / \#66736c                                  | Text / secondary text                  |
| --rule                                     | \#d9ded6                                             | Borders, dividers                      |
| --brand                                    | \#e51932                                             | RSG logo only — never errors or delete |
| --accent / --accent-strong / --accent-soft | \#0b6e4f / \#085a41 / \#dff0e8                       | Pay button, selected, success, sent    |
| --warn / --warn-soft                       | \#a35a00 / \#fbecd2                                  | pending, held badge                    |
| --danger / --danger-soft                   | \#7a1a12 / \#f3dcd8                                  | Errors, red sync strip, delete         |
| --tape / --tape-2 / --tape-rule            | \#17211d / \#212d28 / \#33423b                       | Receipt panel                          |
| --tape-ink / --tape-muted                  | \#f1f4ee / \#9aa8a0                                  | Text on the receipt panel              |
| --display                                  | Bahnschrift, 'DIN Alternate', 'Segoe UI', sans-serif | Logo, totals, receipt number           |
| --body                                     | 'Segoe UI', system-ui, Roboto, sans-serif            | Everything else, base 14–15 px         |

UI rules:

- Built for 15" POS laptops (1366×768): top bar 52 px, list rows 40 px, dialogs ≤ 560 px wide. The scale setting covers other screens.

- Numbers use tabular figures; money as 12 500 (space thousands, no decimals for сум unless the price has them).

- Corners 8 px, 1 px borders, no shadows except dialogs.

- Every button has a visible focus ring; all actions reachable by keyboard.

- Translations in lang/ru.json and lang/uz.json; copy the keys from ReactPos src/i18n.ts so wording stays identical. Uzbek uses Latin script with ‘ (U+2018) in o‘ and g‘.

## Structure, testing, deployment and build order

**Project layout**

app/  
Dalion/ ODataClient, DalionGateway, InvoiceBuilder, DalionException, ObjectNames  
Auth/ DalionGuard, DalionUserProvider  
Jobs/ SyncCatalogJob, SendSaleJob, RetryPendingSales, SyncSaleStatus  
Livewire/ Auth/Login, Till/Screen, Till/Catalog, Till/Receipt, Dialogs/\*, Sales/Index, Settings/Page, Admin/Tills  
Models/ Base, Till, TillDevice, Cashier, Product, Unit, Barcode, Customer, Sale, SaleLine, HeldReceipt, OpenReceipt  
Services/ ReceiptService (numbering, totals, VAT part), CatalogImporter, BaseSwitcher  
Payments/ UzqrGateway, NullUzqrGateway  
Http/Middleware/ EnsureTillDevice, EnsureTillConfigured  
resources/js/ app.js, scanner.js, hemi/display.ts, hemi/transport.ts, qr.ts  
lang/ ru.json, uz.json  
tests/Feature/ Fake1C (Http::fake router), \*Test.php

**Tests** (Pest). tests/Support/Fake1C answers OData URLs like the simulated server used for ReactPos: catalogue pages, the SliceLast(Condition=…) form, «лишние сегменты» for refused forms, 401 for a wrong password, empty-body 201 on POST.

- [ ] Login: success, wrong password, wrong base, 1C down with and without a previous login

- [ ] Price query fallbacks pick the first working form and remember it

- [ ] Stock fallbacks and PHP filtering by warehouse + firm

- [ ] Invoice payload: discount from an edited price, raised price, no contract → not posted, contract → Post()

- [ ] SendSaleJob twice for the same sale creates one Счет

- [ ] 1C down: sale stays pending, red strip shows, retry sends it

- [ ] New customer goes into "Retail", folder created once

- [ ] Held receipts: hold, disabled while a receipt is open, return keeps the number

- [ ] Base change: blocked with pending sales, same base, not OData, 401 → login, success clears data

- [ ] Browser test (Dusk or Playwright): scan → pay → Чек закрыт on 1366×768

**Deployment on the DALION server**

1.  PHP 8.3 + FastCGI on IIS, Composer, MySQL; site pos with HTTPS binding; web.config rewrite to public/index.php.

2.  .env: APP_URL=https://\<server\>/pos, DB\_\*, QUEUE_CONNECTION=database, DALION_DEFAULT_BASE=demo, DALION_HOST=http://127.0.0.1.

3.  composer install --no-dev, npm ci && npm run build, php artisan migrate --force, php artisan pos:admin.

4.  NSSM services: php artisan queue:work --tries=1 --sleep=2 and php artisan schedule:work.

5.  Lock OData: in IIS for the 1C publication (/demo), IP Address and Domain Restrictions → allow 127.0.0.1 and ::1 only, deny others.

6.  In 1C: publish the 11 objects; give cashier users rights to read them and to write Счет and Контрагенты.

**Build order** (confirm each stage before starting it)

1.  Skeleton: Laravel + Livewire + Tailwind, tokens, layout, RU/UZ, admin guard.

2.  ODataClient + DalionGateway + Fake1C tests (reads only).

3.  1C login, till binding, settings page with live lists.

4.  Catalogue sync job and the till screen (catalogue, search, scan, receipt, line dialog).

5.  Customers (search, create in Retail, default customer).

6.  Payment, sales table, SendSaleJob, Sales page, red strip, retries.

7.  Held receipts and open-receipt recovery.

8.  Hemi display, scale setting, base change.

9.  Deployment on the server, IIS OData lock, end-to-end test with the demo base.
