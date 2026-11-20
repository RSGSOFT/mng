# Task for the 1C developer: connect ДАЛИОН to the CRM

Date: 2026-11-17. Please read the whole brief before you start, and do step 0 first.

## 1. Goal

Make ДАЛИОН: Управление магазином.ПРО exchange data with our CRM automatically, through the CRM's REST API. 1C always starts the connection; the CRM never connects to 1C.

- **1C sends to the CRM:** units, item groups, items (with prices, accounting codes and barcodes), warehouses, stock with cost, customers, payments, supplier goods receipts.
- **1C takes from the CRM:** new or changed customers, and documents: orders, invoices, agreements, delivery notes (with serial numbers), payments, goods receipt results, write-offs, stock corrections. 1C creates or updates its own documents from them and confirms each one back to the CRM.

## 2. What to read first

| Document | What it is |
|---|---|
| `docs/integration-1c.md` | The full guide for the 1C developer: access, schedule, first load, field mapping, errors, BSL code samples, go-live checklist. **This is the specification.** |
| `docs/integration-1c.ru.md` | The same guide in Russian. |
| `docs/openapi/1c-integration.yaml` (also at `https://<crm-host>/api/docs`) | The exact API contract. If anything disagrees, this file is right. |
| `docs/specs/02-1c-integration.md` | The background and the business rules behind the integration. |

Base URL: `https://<crm-host>/api/v1/integration/1c`. A test CRM and a test token will be provided.

## 3. Our 1C setup

- ДАЛИОН: Управление магазином.ПРО 2.0.16.01, on vendor support (ВЦ «СофтБаланс»), mode "edit while keeping support".
- Platform 8.3.15 (8.3.24 is also installed). Ordinary application, **ordinary forms**, thick client.
- Production: one central infobase, client-server, MS SQL. For development use a **copy** (.dt) of production, never production itself.
- **Already built (06.11.2026)**, see `D:\projects\1c\Dalion`:
  - the "ОбменAPI" exchange plan: node `API`, 28 documents and 10 catalogs, with barcode changes registered through the `ОбменAPI_Штрихкоды` subscription;
  - the "ОбменAPI" and "ОбменAPIСобытия" common modules;
  - the ИспользоватьОбменAPI, АдресAPI, ТокенAPI, РазмерПакетаAPI and МаксПакетовЗаЗапускAPI constants;
  - the ОтправкаИзмененийAPI scheduled job (every 15 min, runs as user `API`);
  - the `ОтправкаИзмененийAPI.epf` monitor.

**Important:** the current ОбменAPI sends one generic packet (`{node, messageNo, objects:[...]}`) to one address. **The CRM does not accept that format.** The CRM has separate endpoints with their own fields (`/items`, `/item-stock`, `/customers`, `/payments`, `/goods-receipts`, `/outbox/...`). Keep the parts of ОбменAPI that work (change registration, constants, scheduled job, monitor, locking, log) and rebuild the sending so that it follows the CRM contract.

## 4. Step 0: mapping and questions (before any code)

Send us a short document with:

1. **Object mapping.** For every CRM entity in section 5 of the guide (unit, group, item, warehouse, stock, customer, payment, goods receipt) and every CRM document in section 5.5, list the ДАЛИОН object and the fields you will use. Mark anything that has no source in ДАЛИОН.
2. **Answers to these questions (with your proposal):**
   - **Prices.** The CRM keeps one sale price and one purchase price per item. ДАЛИОН has price categories per store (РегистрСведений.ЦеныНоменклатуры, КатегорииЦенСкладов). Which category should be sent?
   - **Item characteristics** (ХарактеристикаНоменклатуры). The CRM has no characteristics. Should each characteristic be sent as a separate item, or should the item be sent once?
   - **Cost** for stock: from РеквизитыПартийНоменклатуры or another source?
   - **Customers.** The CRM matches customers by tax ID (INN) only, and skips any without one. How many ДАЛИОН Клиенты have an INN? Where is it stored?
   - **Suppliers** for goods receipts. Where are they and their INN stored?
   - **Documents from the CRM** (section 5.5 of the guide). Which ДАЛИОН document should each event create? Which events cannot be supported?
   - Does ДАЛИОН ask for a protection key in **background sessions** (the scheduled job)?
3. **Plan and estimate** for each stage in section 5 below.

We confirm the mapping and the answers, and only then you start coding.

## 5. Stages

| Stage | Scope | Done when |
|---|---|---|
| 1. Connection | Settings (address, token, signing secret), `GET /ping`, HMAC signing, request log | Ping returns `integration_enabled: true` from the 1C server |
| 2. Catalog and stock | Units → groups → items (prices, codes, `is_serialized`, `barcodes`) → warehouses → stock. Full snapshot (first load, nightly/weekly) and delta (by change registration). Check results with `GET /batches/{id}` | The first load gives `processed` for every batch; a change in 1C reaches the CRM within 15 min |
| 3. Customers both ways | `POST /customers`; `GET /customers/pending` → create/update in 1C → `POST /customers/ack` | A customer created in the CRM appears in 1C with its GUID; a change in 1C reaches the CRM |
| 4. Documents from the CRM | `GET /outbox/pending` for the `orders`, `payments` and `warehouse` feeds → create/update ДАЛИОН documents → `POST /outbox/ack` (applied or rejected, with the 1C number) | Each event type agreed in step 0 is created in 1C and acknowledged; a rejected ack shows its message in the CRM |
| 5. Payments and goods receipts from 1C | `POST /payments`; `POST /goods-receipts` and `PUT /goods-receipts/{crm_id}` | Payments arrive with the right status; a receipt goes through the CRM and comes back as `goods_receipt.posted` |

## 6. Rules that must be followed

- **Data ownership** (section 7 of the guide). 1C owns items, prices, codes, warehouses, stock and cost. The CRM owns orders, invoices, agreements, deliveries and serial numbers. 1C must not send serials, pictures or warranty data.
- **Idempotency.** Every push has a new `batch_id` (UUID), stored in 1C with the package until a 2xx answer arrives. A retry uses the **same** `batch_id`. Take the change registration off only after a 2xx answer.
- **Limits:** at most 60 requests per minute per token; at most 1000 records or 10 MB per batch; 200 customers per request; 50 goods receipts per push.
- **Errors:** retry 429/5xx/network errors with backoff (5 s, 30 s, 2 min, 10 min); do not retry 401/403/422 blindly. Errors go to the event log (event "ОбменAPI") and are shown in the monitor.
- **Security:** keep the token and signing secret only in protected storage (a password-mode constant or `БезопасноеХранилищеДанных`), never in code or in the log. Use HTTPS. Signing (`X-Timestamp`, `X-Signature`) is required when 1C connects over the internet.
- **Do not break ДАЛИОН:**
  - change as little of the vendor configuration as possible;
  - do not touch the other exchange plans (Основной, Б_ОбменССайтом, ДатаМобайл_СписокТСД and so on);
  - do not send cash receipts (Справочник.Чеки); that is a separate decision;
  - the exchange must not block users' work (no long locks, run in the background).
- **Code:** the BSL samples in section 10 of the guide (signature, sending with retry, batching, outbox pull) may be reused. Files go in UTF-8 with BOM.

## 7. What we expect back

1. The step 0 document (mapping, answers, plan).
2. The configuration changes as a `.cf` file (or `.cfe` extension, if you propose that), with a list of changed objects. These will be merged into production with "Compare and merge".
3. The updated `ОтправкаИзмененийAPI.epf` monitor. It must show settings, queue, log, last contact per feed, "Send now", "Pull now", "Register all" and file mode.
4. A short installation guide for production: user `API`, scheduled job, unlocking scheduled jobs in the cluster, HTTPS certificate, first load order.
5. Proof of tests against the test CRM: every item of the go-live checklist (section 11 of the guide) ticked.

## 8. Contacts and access

- Test CRM address and token: provided by the CRM administrator (Settings > Integrations > Tokens). The token is shown only once; keep it safe.
- Questions about the API contract go to the CRM team. Send the `request_id` from the error answer; it helps find the request in the CRM log.
