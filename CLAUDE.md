# rsg-mng

RSG back office (Laravel): the bridge between 1C (DALION) and RSG employees. Employees work in this app instead of in 1C; the app reads from and writes to 1C over OData, and 1C stays the system of record. Users have roles: admin, director, manager, operator, cashier, accountant, financist, warehouse operator, delivery, import manager, export manager, service engineer, project manager. Admin is for IT settings (users, tills, sync); director sees all orders and reports and gives the top business approvals. The manager owns orders and customers and decides; the operator does the routine work (sends invoices, arranges delivery, prints price tags). One person can hold several roles at once, so always check "has role", never "is role". Every person has their own personal login; there are no shared accounts. The login and password are the person's 1C login and password: the app checks them against 1C at sign-in and stores them as the HTTP Basic token that 1C OData expects, so it can call 1C as that person and sign-in still works when 1C does not answer. The Basic token is only base64 and is as sensitive as the password itself: store it encrypted (`Crypt::encryptString`), never log it, never send it to the browser. Roles are assigned in this app, not taken from 1C. There is exactly one 1C base (no multi-base support; ignore the brief's `bases` table and "change base" feature unless told otherwise). The POS till is one small module served under the `/pos` route; the other back-office modules are not specified yet — do not assume the whole app is the till.

Known modules so far: POS till (cashier, `/pos`), price tag printing (operator) and price checkers (in-store devices where a customer scans a barcode and sees the price; the devices and what their screen shows are configured in the admin panel; the hardware is 10-inch screen devices, so the checker is a full-screen web page). All read the same synced catalogue (items, barcodes, prices).

Price tags print from the browser through the Windows printer driver: mainly label printers with roll paper (one tag per page, page size = tag size in mm), sometimes A4 sheets. No raw printer commands (ZPL/TSPL) and no local print agent.

Company-wide 1C settings (decided 2026-11-20, replacing the earlier "price type per location"): the admin sets, once for the whole company, the one 1C price type that is the sell price, the one main warehouse and the one firm. Every till, price checker, price tag and order uses them. Locations still exist, but only to group tills and price checkers; they do not carry a price type, warehouse or firm. (The brief stores these on each till; ignore that.)

Price checker decisions (2026-11-20). The copied CRM's price checker (`app/Livewire/PriceChecker`, `app/Support/PriceChecker`, Settings → price checker devices and design) is kept and adjusted:

- One design for all devices (as the CRM has it); no per-location or per-device design.
- No stock on the checker at all: remove the "show stock" option and the stock lookup, so the checker never depends on 1C being up.
- Item pictures are uploaded in this app (as the CRM has it), not taken from 1C.
- Idle screen: logo and a short text the admin can change (as the CRM has it); no slideshow.
- After a scan, the screen also shows a QR code with the item's web link when the item has one (the same per-item link typed in this app that price tags use).
- The devices are 10-inch Windows machines: the checker runs in Chrome or Edge in kiosk mode with a keyboard-type scanner.

Price tag decisions:

- Sizes: 58 × 40 mm and 58 × 30 mm on rolls, plus other sizes; a template can be any size in millimetres.
- Fields a template can show: name and long name (both come from 1C — confirm the long-name field from a real response, do not guess it), price, barcode, article, 1C code, unit, print date, logo, free text. No old-price / promotion element for now.
- Barcodes: the item's ordinary barcode, plus an optional QR code with a link to the item on RSG's web page. The link is typed in this app per item (app-owned data, not from 1C); the QR is drawn only when the item has a link.
- Templates may be created and changed by operator, manager and admin.
- Choosing items to print: scan, search (the whole synced catalogue is searchable), whole folder, "price changed since last print" list, "new items" list. The sync must therefore record when an item first appeared and when its price last changed.

Price tag layouts come from a label designer: a WYSIWYG template editor whose elements are bound to item data (name, price, barcode, article, unit and so on). The `/label-designer` skill is the starting pattern (drag, resize, 0.5 mm snap, overlap highlight), but it was written for marking-code labels on Laravel 10 with PDF output, so adapt it rather than follow it literally.

## Order flow (core of the back office)

The POS creates orders for both retail and B2B customers, with the same till interface. Managers, operators and accountants then work on those orders in the normal PC web interface. After the POS closes an order, three tracks run on it, in parallel or in any order:

- Payment. Retail cash or card: the cashier takes payment and completes the sale at the till. B2B: the POS closes the order as B2B without payment; the accountant or financist later checks the payment status and may enter payment documents (a bank integration is a possible later step).
- Documents (B2B only), held by the accountant as checkbox statuses: agreement sent, доверенность received, счёт-фактура sent.
- Fulfilment, held by the manager, operator or warehouse operator: collect the items, record serial numbers, then hand over. Hand-over varies per order: the customer takes small purchases at the till straight away, waits for collection, picks up later, or the goods go out with RSG's own delivery (the delivery role) or a courier.

Do not model this as one linear status; each track has its own state.

Order rules decided with the owner:

- Orders are also created away from the till: for phone, Telegram or email orders the manager enters the order in the back office on a PC.
- Hand-over rule: goods may leave only if (1) the order is paid in full, or (2) the customer is a trusted company and a manager or director releases the order on trust, or (3) the order is pay-on-delivery with RSG's own driver. For B2B the доверенность must also be recorded or marked not needed. Warehouse and delivery staff see one "may release" indicator and never judge payment themselves.
- Trusted companies: only the director marks a company as trusted, with a number of days to pay and a maximum debt. Above the maximum the release still goes through and the director is notified. The flag is app-owned data; the catalogue sync must never overwrite it. The person who releases on trust is recorded as the responsible employee, and the name goes into the order comment.
- RSG's own driver may take payment on delivery, cash or card (the driver carries a card terminal), and records it on a phone. Full payment only: otherwise the driver brings the goods back. The driver cannot change prices or lines. Cash is handed to the cashier the same day; the cashier counts it and confirms in the app.
- "Goods left, not yet written off in 1C" list: one row per hand-over with everything needed to make the 1C stock document. The CEO team (director role) works it daily, ticks each row and must enter the 1C document number. Until a row is ticked, its goods count as unavailable: available stock = live 1C stock − goods on open orders not yet handed over − goods handed over but not yet ticked.
- The B2B customer's счёт на оплату is printed from this app and carries this app's order number.
- An unpaid invoice and its prices are valid for 5 working days; then the manager extends, reprices or cancels.
- Taking part of an order now and the rest later is done by splitting it into two orders; one order has one hand-over.
- After the till closes an order, the manager may change or cancel it; if it is already paid, the financist must also agree.
- Anyone may change a price or give a discount, with no limit; every price change is recorded with the person's name. A discount above 10% (a setting in the admin panel) sends the director a message; it never blocks the sale.
- Retail sales need a fiscal receipt and the till must issue it itself, through the virtual cash register (виртуальная касса) the shops use. The fiscal operator is HIPPO. Its API has not been studied yet — get its real documentation before designing the integration; do not guess its endpoints or fields. This overrides the brief's "no fiscal printing".

When the Счёт is sent: for a retail order, when the goods have been handed over; for a B2B order, only after the order has passed the whole flow (payment, documents and hand-over all complete). It is then put in the queue and sent to 1C. This overrides the brief, which sends the Счёт as soon as the receipt closes. The document in 1C that reduces stock is made afterwards by the CEO team, not by this app. It is sent as the cashier who created the order (their stored token); if 1C rejects that token, it is sent through the service login with the cashier's name in the comment, so no order gets stuck. Until then the order exists only in this app. The Счёт's date is the date the order was created at the till, not the date the flow finished. Accounting does not need the Счёт in 1C to prepare the agreement or счёт-фактура.

The only document this app writes to 1C is `Документ.Счет` (plus new customers in `Контрагенты`). Shipment, счёт-фактура and payment documents are not created by this app. The track states (payment, document checkboxes, fulfilment, serial numbers) are therefore this app's own data, not 1C's.

Serial numbers do not exist in 1C. This app is the only place they are stored, so serial data (and any per-item "needs a serial number" setting) is app-owned: a catalogue sync must never delete or overwrite it, and it cannot be rebuilt from 1C. A serial number can be recorded at any point (goods arrival is the main one; also during collection, at sale, or later), and much of the existing stock has no serial data at all, so a missing or previously unknown serial must never block a sale.

Still being decided — ask, do not assume, with the accountant: VAT on the Счёт (the brief writes it with no VAT although prices include 12%), and whether new company customers need their own form instead of the brief's "private person in the Retail folder".

Sync: the system periodically loads data from 1C over OData. Both the OData connection (address, service login) and which data sets are loaded, and how often, are configured by the admin in the settings menu — not hard-coded and not in `.env`.

Stock is not synced or stored. The app and 1C run on the same server, so stock is read from 1C when it is needed. This overrides the brief (no `stock` column on products, no stock in the catalogue sync). Selling must still work when 1C does not answer: stock is then simply not shown.

The DALION layer (`App\Dalion`) is shared by the whole app, not owned by POS.

## Module: RSG:pos (`/pos`)

The brief was written as if the till were a standalone app. In this project every till route lives under `/pos` (the brief's `/` is `/pos`, `/login` is `/pos/login`, and so on), and POS code must stay separable from the rest of the app.

Scope of `/pos`: login and selling only. There is no settings page in `/pos`. Everything the brief puts on the till's Settings page or under `/admin` (tills, browser binding, warehouse, firm, price category, currency, default customer, payment methods, sync, base change, screen scale) is managed in the back-office admin panel. Where the brief says otherwise, this overrides it.

Cashier till for shops running DALION: Управление магазином.ПРО (1C). The browser talks only to Laravel; Laravel keeps a copy of the catalogue, queues sales, and is the only thing that talks to DALION OData. Every sale becomes one `Документ.Счет`.

## Source of truth (POS)

- `.claude/pos/RSG-pos-Laravel-prompt.md` — the full POS brief: OData queries, schema, auth, screens, sales flow, jobs, design tokens, build order. Read the relevant section before working on any feature.
- `.claude/pos/designs/*.dc.html` — screen designs (canvas source; reference for markup, colours, sizes).
- `.claude/pos/media/architecture.png` — browser → Laravel → DALION.

If code and brief disagree, ask which is right; do not silently pick one.

## Current state

On 2026-11-20 the whole CRM code base (its commit `0d440bd`) was copied into this folder: Laravel 13, Livewire 4, Tailwind 4, PHPUnit, PHP 8.4. Its 1,308 tests passed here right after the copy. So the code in this repository is still the CRM's: leads, offers, orders, agreements, accounting, stock, tenders, portal, price checker, label designer, Telegram, and the CRM's inbound 1C API. Nothing specific to this project is built yet: no OData client (`app/Dalion`), no `/pos` till, no multi-role users, no 1C sign-in.

The task list is `docs/TASKS.md`: tick a task there when it is built, tested and confirmed by the owner, and add new tasks as they are decided.

"Copy" means merge, not replace: keep the CRM logic that fits, merge in the decisions recorded in this file, and remove what does not apply. When CRM code and this file disagree, this file describes the target; change the code step by step, with the owner's yes for each step, and keep the tests passing.

Already decided about what to drop or change from the CRM:

- This is a local, in-house system. Skip everything that shares data with outsiders through links: offers shared by a UUID link, the customer portal, bid links.
- Orders must be able to produce a PDF document. (The CRM prints documents as HTML through the browser; a PDF generator is not chosen yet — ask before adding a dependency.)
- Planned addition: integration with the company's Hikvision attendance device (not designed in detail yet).
- The app is the employees' daily workplace: each employee signs in with a password and manages their own tasks and jobs there. A task/job module is therefore part of the product.
- Additional roles: import manager and export manager (the CRM already has import, purchase and transport tender logic that these roles may use).

## Working rules

1. Before writing or changing code, restate what you understood as a question and wait for a clear "yes". Applies to every step, including small follow-ups.
2. For POS, build in the brief's build order (9 stages). Finish and test one stage before starting the next.
3. All DALION calls go through `App\Services\Dalion\ODataClient` / `App\Services\Dalion\DalionGateway` (the brief says `App\Dalion`; the CRM's `app/Services/<Domain>` layout wins). No controller, component or job builds an OData URL by hand.
4. Never invent 1C field names. If a field is not in the brief, ask, or read it from a real response first.
5. Every write to 1C must be safe to repeat: Laravel generates the document's `Ref_Key` (the sale's UUID).
6. User-facing text is Russian and Uzbek (`lang/ru.json`, `lang/uz.json`). Code, comments and identifiers are English.
7. Error messages name the 1C object and say what to do (publish it, give rights, check the address).
8. Towards 1C the app may only read and create. It never deletes and never changes existing 1C data: `ODataClient` must have no way to send `DELETE`, `PATCH` or `PUT`, and nothing may set `DeletionMark`. The only writes are creating a `Документ.Счет` and creating a customer in `Контрагенты`. This is a hard rule with no exceptions; if a task seems to need more, stop and ask. The one permitted action besides create is `Post()` on a Счёт the app has just created: it is posted when the customer already exists in 1C with an agreement (contract); for a new customer or one without an agreement the Счёт is left unposted.
9. Never log passwords or `Authorization` headers. Cashier 1C passwords are stored only encrypted and never sent to the browser.

## 1C demo base (verified 2026-11-20 by real read-only requests)

Address: `http://192.168.1.219:8080/demo/odata/standard.odata` (Basic auth; the owner's login is `Botir`; the password is not stored anywhere in the project — ask the owner, never write it into a file or commit). It answers in well under a second.

Confirmed on this base:

- 736 objects are published, including all 11 the brief needs. Sizes: 3,011 items, 886 customers, 2,826 barcodes.
- The brief's item `$select`, the price form `InformationRegister_ЦеныНоменклатуры_RecordType/SliceLast(Condition='КатегорияЦен_Key eq guid'…'')` and `AccumulationRegister_ОстаткиНоменклатуры/Balance()` all work as written. Stock rows carry `Фирма_Key, Склад_Key, Номенклатура_Key, ХарактеристикаНоменклатуры_Key, КоличествоBalance`.
- Item (`Catalog_Номенклатура`) fields that matter beyond the brief's list: `НаименованиеПолное` (the long name for price tags), `СтавкаНДС`, `ТаснифКод_Key` (looks like the tax classifier code needed for fiscal receipts — confirm), `ОсновноеИзображение_Key`, `МаксСкидкаИспользовать` / `МаксСкидкаЗначение`, `КатегорияТовара_Key`.
- Barcode register fields: `Номенклатура_Key, ХарактеристикаНоменклатуры_Key, ЕдиницаИзмерения_Key, Штрихкод, ТипШтрихкода_Key, НеИспользуется`. Unit fields: `Owner` (the item), `Description`, `Коэффициент`.
- Customer (`Catalog_Контрагенты`) also has `ЮридическийАдрес`, `ПочтовыйАдрес`, `ОсновнойСчетКонтрагента_Key` (bank account), `ПлательщикНДС`, `АдресЭлектроннойПочты`, `ДоговорДляЗаказов_Key`, so the buyer details an agreement needs can largely come from 1C.
- `Document_Счет` also has `Автор_Key`, `Статус`, `СтатусОплачен`, `СтатусРезерв`, `Курьер_Key`, `АдресДоставки`, `ДатаОплаты`, `ДокументОснование_Key`, and the table parts `Товары` and `Услуги`.
- Price categories: Закупочная, Розничная, Закупочная USD, Розничная USD. Warehouses: ICETEC, Списание, Основные средства, Торговый зал. Firms: ICETEC, Основная фирма.
- The goods arrival document is `Document_ПриходнаяНакладная`. Payment documents: `Document_ПриходныйКассовыйОрдер` (cash in), `Document_ПлатежноеПоручение` (bank). Their fields have not been read yet — read a real row before using them.

Only GET requests have been sent to this base so far. Nothing has been created in it.

Owner's decisions on 1C data (2026-11-20): price categories, warehouses and firms are loaded into admin settings and the admin chooses the sell price, the purchase price (seen only by admin and director), the main warehouse and the firm there; all customer contracts are loaded; customer bank details are not in 1C and are typed in this app; the 1C user list is not loaded (it has no passwords anyway) and a person is added at first sign-in, then given roles by the admin; when creating a Счёт the app also fills delivery address, phone, contact person, courier and the paid status; the real base is the same 1C program as the demo base with OData already on.

`docs/1c-data-map.md` lists every 1C object and field the app reads or creates, where it lands in the app, and a status (decided, proposed, later, not planned) the owner sets. Keep it in step with any change to what is loaded from or sent to 1C.

## Merge decisions (owner, 2026-11-20)

How the copied CRM is merged with this project's decisions. Where an older line in this file says otherwise, this section wins.

Sign-in and people
- Every employee has a 1C user and signs in with the 1C login and password; there are no app-made passwords and no local admin account. Because nobody can sign in before 1C is reachable, the first 1C address comes from `.env`; after that the admin manages it in settings. Remove the CRM's email sign-in, password reset and local admin command.
- Rights come only from the roles a person holds: remove the CRM's department-based rights. Departments themselves are kept as a label (changed 2026-11-20, replacing the earlier "no departments"): the admin keeps the list of departments and puts each employee into exactly one. A department groups people and projects and gives no rights.
- Several roles add up: a person has the rights of all roles they hold. An administrator opens and sees everything and manages the settings, but approves or changes business documents only when they also hold a business role such as director (decided 2026-12-21, replacing the CRM rule "the admin has all rights").
- Projects and project tasks (decided 2026-11-20; the company has a software and project department):
  - A project is either a job for a customer (linked to the customer and usually an order: installation, setup, integration) or internal work (for example developing our own software). One project list covers both.
  - A project belongs to one department.
  - Tasks are grouped under a project and shown as a board with columns (To do, In progress, Check, Done); a card moves from column to column. On a phone the columns become a list grouped by step. Each task has a responsible person and a deadline.
  - Who sees what: everyone in the project's department sees the project and all its tasks; director and admin see every project; anyone else sees only the project tasks given to them, in their "my work" list.
  - A project is treated like a product. Each project has exactly one owner, a named employee (a product owner), who answers for it from the first idea to the finished product: decides what is done first and accepts finished tasks (moves them from Check to Done). There is no separate "leader".
  - A finished project is not closed: it gets the status "product" and lives on with the same owner and the same board, where fixes, improvements, new versions and support requests keep arriving.
  - New role "project manager": creates projects, names the owner and hands out tasks. Members may add tasks inside their own department's projects and move their own cards.
  - Project tasks also appear in the responsible person's "my work" list, next to the tasks the app creates from orders.
- Default role for a new person (decided 2026-11-20): someone who has signed in but has not been given roles yet gets one built-in default role. With it they see the whole menu, but every item is shown disabled (visible, not clickable), there is no dashboard, and the only page that works is the instructions (help) page. The admin then replaces it with real roles.
- Managers and operators can open every order and customer. Every document has a "created by" person.

Customers and sales chain
- Customer card = data from 1C (name, ИНН, phone) plus this app's extras: trusted mark, days to pay, maximum debt, contact people, notes. Remove the CRM's hand-typed full card and its customer exchange with 1C.
- Leads and offers: hidden from the menu for now, code kept.
- Purchasing (suppliers, carriers, purchase and transport tenders, purchase orders) stays as in the CRM, with supplier bids typed in by employees only; import manager and export manager work there.
- Service (repair tickets, customer equipment, warranty) stays, with the service engineer role.

Payments and accounting
- An order can be paid in several parts; no payment plan (remove prepayment percentages and schedules). Goods leave under the hand-over rule above.
- Keep all the CRM's accounting tools: second-person approval, ledger, monthly period lock, debtor ageing, reminders.
- Payments are entered in this app. Sending payment documents to 1C is planned for later: keep the structure and the sync-status field, but do not build the sending now. When it is built, the payment document becomes the third thing the app may create in 1C (still no update, no delete).
- Agreements: keep the CRM's full contract tracking (templates, generated text, review, signing, end date, renewal). Accountants generate agreements with an agreement constructor (next thing to build; the owner's sample is `c:\Users\user\Downloads\Telegram Desktop\ДОГОВОР 2442026.pdf` — it also contains a passport scan, so never copy that file into the repository):
  - An agreement is made of numbered blocks (sections 1, 2, 3… with clauses 1.1, 1.2…). There are several templates.
  - For each customer, and even for each order, any block can be swapped for another variant chosen from a drop-down list, or edited by hand. Numbering follows automatically.
  - The table of goods in the agreement comes from an Excel file the accountant uploads (the accounting software has its own item list). Matching those rows to this app's items is a possible later step, not now.
  - Where the buyer's details come from (1C or another API source) is undecided; for now they must be enterable by hand.
  - The copied CRM already has a template engine with `{{ group.key }}` placeholders, clause support, a lines table and amount in words (`app/Services/Agreements`); build the constructor on it rather than beside it.
- A return after hand-over is done in 1C only. This app handles cancelling before hand-over, with the refund recorded.
- A trusted company that is late with an older payment may still take goods on trust; the director is notified.

Warehouse and serial numbers
- Goods arrival: the app reads the arrival document from 1C and creates a task for the operator to enter the serial numbers against it.
- Purchase (incoming) prices are visible only to admin and director.
- Keep shelf/cell places. Remove write-off acts, stock adjustments and the "CRM vs 1C" stock comparison.
- If 1C shows not enough stock, warn and allow the order.
- The cashier never enters serial numbers at the till; the warehouse operator or operator enters them later. A missing serial never blocks.

Other
- Telegram is used only to send notifications to staff. No webhook, nothing incoming: remove the customer chat, lead capture from Telegram and the AI assistant (and the Anthropic SDK dependency).
- Languages: Uzbek (default) and Russian. Remove English.
- Order PDF: a download button that produces a real PDF file. This needs a PDF library; ask the owner before adding the dependency.
- Tasks: one "my work" list per employee, fed both by tasks the app creates from the work (collect, deliver, enter serials, send счёт-фактура) and by tasks added by hand.
- Fiscal receipt: if HIPPO does not answer, the sale closes with the status "not fiscal" and is not sent to 1C until the fiscal receipt has been issued.
- Hikvision attendance: for now only store the device's events in the database; no screens or reports yet. There is one device, model DS-K1T343EWX (a face recognition terminal, firmware V4.48.0; read from the device itself on 2026-11-25, replacing the earlier "MWX"); everyone passes the same device coming in and leaving. Its address on the local network is 192.168.1.135 (192.168.1.125 is a camera, not the terminal). The admin manages the address and the device login in Settings → Attendance terminal (`App\Services\Hikvision`, built 2026-11-25: connection settings and a connection test only); the device password is stored encrypted and never written into a file or commit. The app only reads from the device: `HikvisionClient` has `get()` and nothing else, and changing anything on the terminal (people, faces, door, clock) needs the owner's decision first. Verified on the device: it answers over HTTPS only (port 80 redirects) with a self-made certificate and HTTP Digest login; `/ISAPI/System/deviceInfo` and `/ISAPI/System/time` (XML); `/ISAPI/AccessControl/AcsEvent/capabilities?format=json` says events are searched by time range and employee number, at most 30 per request, and each event carries time, employeeNo, serialNo, currentVerifyMode and attendanceStatus. Its clock is set by hand (no NTP). A real page of events and the list of enrolled people have not been read yet: read them before designing the events table, do not guess fields.
- Attendance check at sign-in (decided 2026-11-20, to build after the Hikvision events are being stored):
  - If the employee has not passed the attendance device today, they are still let in and see a warning; it never blocks work.
  - The director gets a Telegram message at once when someone works in the app without having passed the device.
  - The admin can mark a person "no attendance check" (drivers, people working outside the office, the director); such a person is never warned or reported.
  - The check may run several times a day, not only at sign-in. For each employee and day, attendance is the first pass (arrival) and the last pass (leaving).
  - If the device cannot be read, everyone signs in normally with no warning, nobody is treated as "not passed", and the admin is told the device does not answer.

Resolved without a question (only one answer fits the decisions above): remove the CRM's inbound 1C API, tokens, outbox feed and API docs page; remove the portal, bid links and customer requisitions; `OrderStatus` becomes the fulfilment track and `OrderPaymentStatus` the payment track; the payment gate moves from start of collection to hand-over; one hand-over per order (no partial delivery); till sales are rows in `orders` with source "pos"; keep app-side stock reservations; 1C references keep the CRM's `external_id` naming (not `*_ref`); remove item and customer file import (keep serial file import); fix the theme to the light RSG look.

## Reference project: `D:\OSPanel\home\crm`

The owner's existing "global CRM" (Laravel 13, Livewire 4, Tailwind 4, PHPUnit). Decision (2026-11-20): this project starts as a copy of the whole CRM code base, and what is not needed is then removed or changed. Never copy the CRM's `.env`, `.git`, `vendor`, `node_modules`, `storage` contents or database files. This project follows its structure and conventions: `app/Actions/<Domain>`, `app/Services/<Domain>`, `app/Livewire/<Domain>`, `app/Enums`, `app/Policies`, `app/Support`, specs under `docs/specs`. Before adding a new kind of file here, look at how the CRM does it and do the same. Read it only; never edit that project from here.

The one deliberate difference is the 1C integration. In the CRM, 1C calls the CRM's API and the CRM never connects to 1C. Here it is the opposite: this app connects to 1C over OData (read and create only, as described above). Do not copy the CRM's `OneC` inbound API, tokens or outbox feed.

## Back-office UI

- Light theme, mobile first, built with Tailwind CSS: design for a phone width first, then widen with breakpoints. Lists reflow into stacked cards on a phone; no screen may need horizontal page scrolling.
- Colour scheme comes from the RSG logo (`d:\projects\1c\Dalion\ReactPos\public\favicon.png`): RSG red `#e51932` on white. In the back office, red is the primary colour (primary buttons, active navigation). Neutrals are Tailwind zinc. Status colours must stay distinguishable from the brand red by text and icon, not by colour alone.
- Mock designs of the admin panel: https://claude.ai/artifact/GwQzyyZgMhzCimpBUa9MQD
- The dark "receipt tape" tokens and the "red is for the logo only" rule in the brief apply to the `/pos` till screens only.

## Conventions

- 1C references: `uuid` columns named `*_ref`.
- Migrations (owner, 2026-12-21): one file per table, named `create_<table>_table`. While the app is in development there are no `add_...` migrations: edit the create file of the table, then the database is recreated with `migrate:fresh`.
- Money follows the CRM: integer minor units in `*_minor` columns plus a `char(3)` currency, handled through a `Money` class, never floats (this replaces the brief's `decimal(15,2)`). Quantities are `decimal(15,3)` handled as strings.
- Layering follows the CRM: an Action (`app/Actions/<Domain>/<VerbNoun>`, one `handle()`, the acting `User` passed in, writes inside `DB::transaction`, throws a domain exception with a translated key) is called by a class-based Livewire component, which authorizes, validates, calls the action and flashes the result. Reusable logic lives in Services. Status changes go through one `Transition<Thing>` action with an append-only status history.
- Authorization follows the CRM's pattern (`config/permissions.php` read by a `PermissionMap`, one policy per model, route `->can()`, a permission-filtered `config/navigation.php` menu), adapted for several roles per user: the CRM has one role per user, this project needs a role pivot.
- Translations follow the CRM: PHP array files per module under `lang/<locale>/`, keys shaped `{area}.fields|actions|flash|errors.*`, no literal strings in Blade (this replaces the brief's `lang/ru.json` / `lang/uz.json`).
- Tests are PHPUnit feature tests per domain folder, as in the CRM (this replaces the brief's Pest).
- Sign-in is the one place that does not follow the CRM: the CRM uses email and a local password, this project uses the person's 1C login and password.
- `--brand` red (#e51932) is for the RSG logo only, never for errors or delete.
- Target screen 1366×768; all actions reachable by keyboard (F9 pay, F2 search, F4 customer).

## Commands

`php` and `composer` are not on PATH on this machine. Use OSPanel's PHP 8.4:

```
D:\OSPanel\modules\PHP-8.4\PHP\php.exe artisan test --compact            # whole suite, about 2.5 minutes
D:\OSPanel\modules\PHP-8.4\PHP\php.exe artisan test --compact --filter=Name
D:\OSPanel\modules\PHP-8.4\PHP\php.exe vendor/bin/pint --dirty --format agent
D:\OSPanel\modules\PHP-8.4\PHP\php.exe D:\OSPanel\modules\PHP-8.4\ospanel_data\default_data\composer\composer.phar install
npm run build
```

The local database is SQLite at `database/rsg-mng.sqlite` (set in `.env`).

Environment: Windows, OSPanel (`D:\OSPanel\home\rsg-mng`). Production is IIS + PHP FastCGI on the DALION server, with the queue worker and scheduler as NSSM services.

## Coding rules inherited from the CRM (Laravel Boost)

These came with the copied code base and apply to all code here. Where they say php artisan, use the full PHP path given under Commands.

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== livewire/core rules ===

# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it. Validate and authorize in actions as you would in HTTP requests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
