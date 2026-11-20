# Project chronology

Kept by the chronicler agent. One section per working day, oldest first.

<!-- last-recorded-commit: 0d440bd -->

## Before git history (2026-10-18 to 2026-10-20)

Git history starts on 2026-10-21 with one large import of already-built work (`f990aa1`). What happened before is reconstructed from the docs in `docs/` and is not tied to commits.

### Done
- 2026-10-18: first database review (`docs/db-review-2026-10.md`): all 38 migrations, models, the 1C inbound path, price resolution and audit logging; the offers-phase migrations were still pending and being written. Review only, no code changed.
- 2026-10-18: Spec 04 (leads) approved for build (job 9), with the defaults in the specs taken per the user's instruction to "take the defaults in the specs and record them".
- 2026-10-19: customer equipment and service tickets built (Spec 09) and the portal catalog with customer requisitions built (Spec 10), both as same-day user requirements. Integration guide for the 1C developer written, version 1.0 (`docs/integration-1c.md`, OpenAPI file in `docs/openapi/`).
- 2026-10-19: second database review (`docs/db-review-2026-10-19.md`), checked on a throwaway MySQL 8.0.41. It covered the `customers` to `partners` rename, stock-off acts, goods receipt 1C origin/status, and found 3 blockers (H-1..H-3) for a fresh `migrate` on MySQL.
- 2026-10-20: migrations squashed into 10 files (128 tables); fresh `migrate`, `migrate:reset` and `migrate` verified on MySQL 8.0.41, which removed H-1..H-3. Full suite: 1037 tests green on SQLite.
- 2026-10-20: leads retention (`php artisan leads:anonymise`, nightly 04:25, default 24 months for closed leads) and "Merge duplicate" on the lead page added (Spec 04 sections 19 and 20). Two DB review L-11 code fixes (stock-off act serial locking, portal user lookup by email).

### Decisions
- Schema changes always go into the original (baseline) migrations, never into new migration files. Saved as a standing preference on 2026-10-20.
- Specs 04 (leads, AC-4 and BR-6) now follow section 18.9: convert to a customer first, then make an offer.

### Specs and docs
- Specs present in `docs/specs/`: 01 customers and items; 02 1C integration (1C always initiates, the CRM never calls 1C); 03 organization, users, portal, tenders; 04 leads; 05 offers; 06 orders, agreements, accounting; 08 import purchase and transport flow; 09 customer equipment and service; 10 customer requisitions. There is no Spec 07.
- Operations guide (`docs/operations.md`): production `.env` checklist, `crm:prod-check`, backups, scheduler and queue supervision, log retention. Status note: `docs/status-2026-10-20.md`.

### Open items / next steps (as left on 2026-10-20)
- The dev SQLite DB still carried the pre-squash migration history and needed `php artisan migrate:fresh --seed` (waiting for a go).
- Run the full suite again after the migration move.
- The user's MySQL was not reachable; host, port and user were needed to run migrations and tests there.
- DB review L-11(a): `GoodsReceiptImporter` lock-for-update gap lock; change to insert-and-catch-unique (safe only with one inbound worker).
- Next specs to continue: 06, 09, 03. Confirm with the business the 24-month retention for closed leads.

## 2026-10-21

### Done
- Repository started: README (`660b077`, `5b94a4d`), then the whole existing Laravel application imported in one commit, about 1,444 files: actions (accounting, stock), Livewire screens, migrations, lang files, tests (`f990aa1`).
- Migration files edited in place and a temporary `.htaccess` added, then removed (`474594a`, `be3c389`).
- Command to create the default administrator from `.env` values (`EnsureAdminUser` action, `config/crm.php`, `routes/console.php`, a feature test), then adjusted (`add50e2`, `fc9c6b8`).

### Notes
- Commit messages for this day, except the README ones, are keyboard noise ("dsvsdvsare eg er" and similar); descriptions above come from the changed files.

## 2026-10-22

### Done
- Label printing and the label designer: label sheet controller, label print page, label template list and editor, `resources/js/label-designer.js`, label element view, tests (`LabelPrintingTest`) (`9218cd6`).
- Same commit: Telegram bot alerts and chats pages, settings for integrations and Telegram, a simple 1C token test, stock-off act document tweaks (`9218cd6`).
- Label layout and data simplified, translations updated in en, ru, uz (`e6f44ff`).

## 2026-11-16

### Done
- Telegram assistant, warehouse cells, price tags, price checker and a regrouped menu (`c33024a`).
- Staff assistant in Telegram: read-only CRM lookups under the asking user's rights (`ef178dd`). Assistant settings and usage pages, a separate staff limit and cleanup of old staff chats (`e9654e6`). The AI assistant got its own menu section, and the `claude-api` subagent was added (`5ce8a84`). Production check warns when the AI assistant has no API key (`e88c872`).
- Price checker screen no longer re-renders its item when the link is replaced; security tests added (`e90b728`).
- Warranty date is compared with the business date in the equipment test (`dbe6494`). Label templates menu item named like its page (`b205454`).
- Demo data, user guide steps and operations notes for cells, price tags, price checkers and the AI assistant (`6c83d9c`).
- One simple password for the dev demo users (`0740a2f`). Unix time sample in the 1C integration guide fixed (`b213254`).

### Specs and docs
- `docs/operations.md` and the user guide extended for the new modules (`6c83d9c`). `docs/integration-1c.md` sample corrected (`b213254`).

## 2026-11-17

### Done
- Seeding in production now creates the default administrator from `ADMIN_*` values (`3bc8e71`).
- Knowledge base: publishing is refused while an article still has a gap to fill (`5a9f719`); "Draft with AI" added and the real API key kept out of tests (`abcaa8c`).
- 1C item barcodes: `ItemBarcode` model and table column, barcode handling in the 1C item upserter and batch validator, barcode lookups in the price checker, labels and cell move, demo data, OpenAPI and integration guide updates (`f02eed6`, message is noise; content read from the diff). Tests for the 1C barcode list and lookups (`5560561`).
- Telegram bot token, username and admin alert id are read from `.env` when none is saved (`a31b3b1`); the bot settings page was reorganized around those `.env` values (`12b09d3`).
- Review findings fixed: packing warehouse, returned units, stock after delivery, amended documents, framework agreements, pending payments, request status, Tashkent dates, service engineers on customer cards (`aae4e1e`).

### Decisions
- Admin role gets every right; sealed bids, maker-checker and own-account rules still apply to everyone (`45eda7d`).
- The project now has a "chronicler" agent (`.claude/agents/chronicler.md`) acting as project secretary, recording steps in `docs/CHRONOLOGY.md` in English. Why: the user wants a secretary to record the project's steps; until now only the git log existed.

- The dba agent (`.claude/agents/dba.md`) now follows the user's standing rule: while the app is pre-release, schema changes go into the original squashed baseline migrations (`2026_10_20_0001xx` to `001000`), never new migration files. Its reviews now name which baseline file to edit for each fix. The agent tells the user when the dev DB needs `migrate:fresh --seed` but never runs it itself. The rule ends once production data exists. Why: the agent's old "never edit applied migrations, add a new one" rule contradicted the user's decision of 2026-10-20.
- The chronicler agent is now registered and can be called by name.
- The 1C side of the integration will be built by the user's 1C developer, not by Claude. Claude wrote the task brief `docs/1c-developer-brief.md`. It points the developer to `docs/integration-1c.md`, the OpenAPI file and Spec 02, and asks for a mapping-and-questions document (step 0) before any coding. Then five stages: connection, catalog and stock, customers both ways, documents from the CRM, payments and goods receipts from 1C.

### Findings
- The existing 1C "ОбменAPI" exchange plan (built 2026-11-06 in ДАЛИОН, outside this repo, in `D:\projects\1c\Dalion`) sends one generic packet `{node, messageNo, objects[]}` to one URL. The CRM does not accept that format. The brief asks the developer to keep the registration, constants, scheduled job and monitor, and rebuild the sending to follow the CRM endpoints.
- Open questions handed to the developer: which price category is the CRM's single sale/purchase price; how to treat item characteristics; the stock cost source; INN coverage of ДАЛИОН customers and suppliers; which ДАЛИОН documents to create for each CRM event; whether ДАЛИОН needs a protection key in background sessions.

### Specs and docs
- `docs/CHRONOLOGY.md` and `docs/1c-developer-brief.md` committed (`f79cf0c`, 2026-11-17).
- Spec 02 (1C integration), `docs/integration-1c.md`, `docs/integration-1c.ru.md` and the OpenAPI files updated for item barcodes (`f02eed6`).
- Spec 06 (orders, agreements, accounting) and Spec 09 (equipment and service) areas touched by the review fixes (`aae4e1e`).

### In progress (uncommitted)
- `.claude/agents/chronicler.md` and `.claude/agents/dba.md` stay uncommitted (corrected 2026-11-18): `.gitignore` excludes `.claude/`. The user has not yet decided whether to track `.claude/agents/`.

### Open items / next steps
- The 1C developer delivers the step 0 mapping-and-questions document; coding on the 1C side starts only after it is reviewed. (Replaces the earlier item about running 1C and building an external data processor, which is no longer Claude's task.)

## 2026-11-18

### Decisions
- Serial numbers may also be registered during a sale. When the warehouse packs an order, staff may type a serial the CRM has never seen. User's choices: all warehouse staff who already register serials may do it (stock manager, warehouse head); limited to the unregistered 1C stock in that warehouse; no reason and no approval, only logged; the serial's source is "Created on sale"; an admin can switch the feature on or off in CRM settings, on by default.
- Before this, Spec 06 BR-SN.6 said "registry mode is the only mode" (unknown serial = refused). The planned BR-SN.13 warehouse-head override (off, reason required) was never built and stays as it is.
- 1C is not told separately: its quantity already includes the unit, and the serial arrives in `delivery.posted`.
- Project agents are tracked in git (user approved). `.gitignore` ignores `/.claude/*` except `/.claude/agents/`; all seven agents (chronicler, claude-api, dba, logistics, pm, security, ui-ux) were committed. (`0d440bd`)

### Done
- `SerialChecker::forDelivery` accepts unknown serials while `unregisteredStock()` is above 0 (1C quantity minus available, reserved, returned and quarantined serials in that warehouse). `ClaimSerials` creates them inside the claim transaction (stock row locked) with source `sale` and event `created_on_sale`. New `SerialSource::Sale`; config `serials.register_at_packing = true`.
- New admin page Settings > Warehouse (route `settings.warehouse`, Livewire `App\Livewire\Settings\Warehouse`), with navigation and uz/ru/en translations.
- Tests: 3 new in `tests/Feature/Stock/DeliveryNoteTest.php`, new `tests/Feature/Admin/WarehouseSettingsTest.php`; the old registry-only test now switches the feature off. Full suite: 1308 tests passed. (`b51b711`)

### Specs and docs
- Spec 06 (orders, agreements, accounting): new rule BR-SN.6a (serial registered at packing), in `docs/specs/06-orders-agreements-accounting.md`.
