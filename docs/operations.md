# Operations guide (production)

Roadmap step 10. Covers deployment checks, backups, scheduler and queue worker supervision,
monitoring, and log retention. Everything runs on our own server. The CRM sends nothing to 1C:
1C pulls from the CRM API (outbox + ack).

## 1. Production `.env` checklist

Run `php artisan crm:prod-check` after every deploy. It exits with code 1 while a blocking item is open.

| Setting | Value | Why |
|---|---|---|
| `APP_ENV` | `production` | Turns off development shortcuts. |
| `APP_DEBUG` | `false` | Debug pages leak internals. The local "any credentials" login only works with `APP_ENV=local` and `APP_DEBUG=true`. |
| `APP_KEY` | generated once, never changed | 2FA secrets and recovery codes are encrypted with it. |
| `APP_URL` | `https://crm.example.uz` | Used for links in e-mails, Telegram and prints. |
| `APP_TIMEZONE` | `UTC` (default) | Business dates use `Asia/Tashkent` where the specs say so. |
| `DB_CONNECTION` | `mysql` (MySQL 8, utf8mb4) | See `docs/db-review-2026-10.md`. SQLite is for development only. |
| `SESSION_DRIVER` | `redis` (or `database`) | |
| `SESSION_SECURE_COOKIE` | `true` | Cookies only over HTTPS. |
| `CACHE_STORE` | `redis` (or `file`) | The database store works but adds queries. Never `array`. |
| `QUEUE_CONNECTION` | `database` or `redis` | A supervised worker is needed (section 3). |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | SMTP | Portal login codes and agreement e-mails. |
| `LOG_STACK` | `daily` | Rotated log files. |
| `LOG_DAILY_DAYS` | `30` | Log retention (section 5). |
| `LOG_LEVEL` | `warning` | |
| `BACKUP_PATH` | e.g. `/srv/backups/crm` | Outside `public/`, ideally on another disk. |
| `BACKUP_KEEP` | `14` | Archives kept. |
| `BACKUP_AT` | `02:30` | Daily backup time, Asia/Tashkent. |
| `HEALTH_TOKEN` | long random string | Needed to see the detailed `/api/health` report. |
| `SECURITY_ENFORCE_TWO_FACTOR` | `true`, or switch it on in Settings > Setup | 2FA for admin, accountant and finance. |
| `ONEC_ENABLED`, `ONEC_INBOUND_ENABLED` | `true` once 1C is connected | Also issue the 1C token in Settings > Integrations. |

Deploy steps:
1. `composer install --no-dev --optimize-autoloader`
2. `npm ci && npm run build`
3. `php artisan migrate --force`
4. `php artisan storage:link` (first deploy only)
5. `php artisan optimize`
6. `php artisan queue:restart`
7. `php artisan crm:prod-check`

Then open **Settings > Setup**. It shows the go-live checklist (company, CEO signatory, bank account, templates, 1C token, warehouses, roles, scheduler, 2FA, demo data).

Before go-live, remove demo data with `php artisan crm:wipe-demo --force`. It refuses if records belong to real users. Add `--catalog` to also remove items, units, categories, stock and serial numbers.

## 2. Backups and restore

```
php artisan crm:backup                     # one archive now
php artisan crm:backup --list              # existing archives
php artisan crm:backup --verify=PATH.zip   # check checksums without restoring
php artisan crm:restore PATH.zip --force   # restore (asks for confirmation)
```

- **What is backed up.** One `crm-backup-YYYYMMDD-HHMMSS.zip` per run in `BACKUP_PATH`. It holds:
  - the database:
    - MySQL: `mysqldump --single-transaction` into `database.sql`;
    - PostgreSQL: `pg_dump`;
    - SQLite: a consistent `VACUUM INTO` copy;
  - all files under `storage/app/private` and `storage/app/public`: signed agreements, attachments, payment proofs, item pictures, serial import files, logo. Temporary uploads are left out.
  - `manifest.json` with a SHA-256 per entry.
- **Client tools.** The MySQL/PostgreSQL client tools must be on PATH. You can also set them in `BACKUP_MYSQLDUMP` / `BACKUP_MYSQL` / `BACKUP_PG_DUMP` / `BACKUP_PSQL`.
- **Schedule.** Daily at `BACKUP_AT`. The newest `BACKUP_KEEP` archives are kept. Turn the schedule off with `BACKUP_SCHEDULE=false` if backups are taken elsewhere.
- **Off-site copy.** This is your responsibility. Copy `BACKUP_PATH` to another machine or storage every day (rsync, robocopy, backup agent). The CRM never uploads archives anywhere.
- **Restore steps:**
  1. The archive is verified first: checksums, allowed entry names only, same database driver.
  2. The app goes into maintenance mode.
  3. The database is replaced. With SQLite, the old file is kept as `database.sqlite.before-restore-*`.
  4. Files are put back and the app comes back up.
  5. Then run `php artisan migrate --force` (if the backup is older than the code) and `php artisan optimize`.
- **Restore test.** Restore the latest archive on a staging server once a month.
- **Do not restore over a newer 1C exchange without care.** After a restore, outbox events created after the backup time are gone. 1C pulls the outbox again; check the 1C exchange log for documents dated after the backup.

## 3. Scheduler and queue worker supervision

The scheduler runs every minute. It handles:
- offer expiry, lead reminders, notification scans;
- agreement lifecycle and the nightly ledger check;
- tender ticks, 1C snapshot expiry;
- housekeeping, the daily backup, and a heartbeat shown in Settings > Setup and `/api/health`.

The queue worker processes 1C inbound batches (queue `onec-inbound`) and queued notifications (`default`).

### Shared hosting (no supervisor, no root)

One cron entry is all the CRM needs. In the hosting panel (cPanel "Cron Jobs" or similar) add, every minute:

```
* * * * * cd /home/USER/crm && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

Use the PHP 8.4 CLI binary the host gives you (often `/usr/local/bin/ea-php84` or `/opt/alt/php84/usr/bin/php`), not the web one.

- **No queue worker.** The scheduler empties the queues (`telegram`, `onec-inbound`, `default`) every minute and stops after `SCHEDULER_DRAIN_SECONDS` (45). A queued job therefore starts within about a minute.
- **`proc_open` disabled.** Laravel normally starts each scheduled command as a child process. When the host disables `proc_open`, the commands run inside the scheduler process instead. This is detected; force it with `SCHEDULER_IN_PROCESS=true`.
- **The cron must run every minute.** Daily tasks are due at one exact minute (00:05, 03:55, 09:00...). A 5- or 15-minute cron skips those that fall between its runs.
- **No cron, or a slower one.** Set a long random `CRON_TOKEN` and let an outside pinger call `https://your-domain/api/cron/<CRON_TOKEN>` every minute. The URL does not exist while the token is empty, and only one run happens at a time.
- **Cache.** Keep `CACHE_STORE=database` (or redis). The scheduler locks need it; `file` does not work for them.
- **Backups.** `crm:backup` calls `mysqldump`. If the host blocks it, use the panel's own database backup and keep `BACKUP_SCHEDULE=false`.
- **Deploy.** Run `php artisan optimize` after each upload. `queue:restart` is not needed, because no worker stays alive between runs.

With a supervised worker (VPS), set `SCHEDULER_DRAIN_QUEUE=false` or leave it on; both read the same queue safely.

### Linux VPS

Cron (`crontab -u www-data -e`):

```
* * * * * cd /var/www/crm && php artisan schedule:run >> /dev/null 2>&1
```

Supervisor (`/etc/supervisor/conf.d/crm-worker.conf`):

```
[program:crm-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/crm/artisan queue:work --queue=onec-inbound,telegram,default --sleep=3 --tries=3 --max-time=3600
directory=/var/www/crm
user=www-data
numprocs=2
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=3600
redirect_stderr=true
stdout_logfile=/var/www/crm/storage/logs/worker.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=5
```

Apply it with `supervisorctl reread && supervisorctl update`. After each deploy, run `php artisan queue:restart`; workers finish their job and restart with the new code.

A systemd timer is an alternative to cron. Create `crm-scheduler.service` with `ExecStart=/usr/bin/php /var/www/crm/artisan schedule:run`, plus `crm-scheduler.timer` with `OnCalendar=*-*-* *:*:00`.

### Windows Server

- **Scheduler.** In Task Scheduler, create a task "CRM scheduler":
  - run whether the user is logged on or not;
  - trigger daily, repeat every 1 minute for 1 day;
  - action `C:\php\php.exe` with arguments `artisan schedule:run`, start in `C:\inetpub\crm`.
- **Worker.** Run `php artisan queue:work --queue=onec-inbound,telegram,default --max-time=3600` as a Windows service with NSSM:
  1. `nssm install crm-worker C:\php\php.exe "artisan queue:work --queue=onec-inbound,telegram,default --max-time=3600"`
  2. Set AppDirectory to the CRM folder and restart on exit.

### Checks

- Settings > Setup shows "Scheduler running" when the heartbeat is less than 5 minutes old.
- `/api/health` reports `scheduler` and `queue`. The queue check fails when the oldest pending job is older than 15 minutes.

## 4. Health check

`GET /api/health`: stateless, no session, limited to 30 requests per minute, never cached.

- **Responses.** Without a token the body is only `{"status":"ok"}` (HTTP 200) or `{"status":"fail"}` (HTTP 503).
- **Detailed report.** Send `X-Health-Token: <HEALTH_TOKEN>`. If no token is configured, requests from the server itself also get details.
- **Checks:**
  - `database`;
  - `cache` (write/read);
  - `storage` (private disk writable);
  - `scheduler` (heartbeat at most 5 minutes old);
  - `queue` (oldest pending job at most 15 minutes old; failed jobs in the last 24 h only warn);
  - `backup` (newest archive at most 26 hours old);
  - `onec_outbox` (events available for 1C to pull; warns if the oldest is over 24 h, because 1C pulls on its own schedule).
- **Monitoring.** Point Uptime Kuma, Zabbix or similar at `https://crm.example.uz/api/health` and alert on non-200.
- **Liveness.** Laravel's `/up` stays available as a simple liveness probe.

## 5. Log and data retention

| Data | Retention | Mechanism |
|---|---|---|
| Application logs (`storage/logs/laravel-*.log`) | `LOG_DAILY_DAYS` (30) | `LOG_STACK=daily`. Rotation deletes older files. |
| Worker log | 5 x 10 MB | Supervisor `stdout_logfile_backups`. |
| 1C inbound batches, payloads, snapshots, integration logs | per model prune rules (Spec 02) | `model:prune`, daily 03:30. |
| 1C outbox events (acked) | per model prune rule (Spec 06) | `model:prune`, daily 03:50. |
| Failed queue jobs | 30 days | `queue:prune-failed`, daily. |
| Login codes, Telegram link tokens, webhook update ids | login codes and link tokens: 1 day after expiry; webhook update ids (`telegram_updates`): 7 days | `auth:prune`, daily 03:55. |
| Serial import files | retention in `config/serials.php`. Batch metadata is kept. | `stock:prune-serial-imports`, daily. |
| Read notifications | `RETENTION_NOTIFICATIONS_DAYS` (90). Unread ones are kept. | `crm:prune-notifications`, daily. |
| Backups | `BACKUP_KEEP` archives | `crm:backup`. |
| Activity log, status transitions, accounting entries, payments, serial history | **kept** (audit trail, legal retention) | not pruned (personal fields of old closed leads are scrubbed, see "Closed lead retention") |

## 6. Incident basics

- Check the latest `storage/logs/laravel-*.log` first. For 1C exchange problems, also check Settings > Integrations > log.
- "Scheduler not running" in Setup: check cron or Task Scheduler and the PHP path.
- Queue backlog: `php artisan queue:failed` and `php artisan queue:retry all`. Check that the worker is up (`supervisorctl status`).
- Lost 2FA phone: an admin opens Users and clicks **Reset 2FA** on that person. This is audited; admins cannot reset their own. The person sets 2FA up again at the next sign-in.
- If the only admin is locked out, run this on the server (records `2fa_disabled` in `auth_events`):
  `php artisan tinker --execute 'app(App\Services\Auth\TwoFactor::class)->disable(App\Models\User::where("email", "admin@company.uz")->firstOrFail());'`

## Telegram log retention (DBA review, 2026-10-20)

- `php artisan assistant:prune-staff` runs every night at 04:22 (scheduler). It deletes staff assistant conversations whose last message is older than `ASSISTANT_STAFF_RETENTION_DAYS` (default 30); the usage rows stay.
- `php artisan telegram:prune` runs every night at 04:20 (scheduler). It deletes rows older than the retention period:
  - `telegram_updates` (webhook de-duplication; Telegram never re-sends updates after 24 hours). In practice these rows are already gone: `auth:prune` (daily 03:55) deletes webhook update ids older than **7 days**, whatever the retention setting;
  - `telegram_messages` without a lead (the bot's message id log; there is no message text in the CRM);
  - `telegram_posts` with status `sent` or `failed` (company-group notifications; `queued` and `retrying` are kept).
- Kept forever: message rows linked to a lead, leads, `telegram_links`, chats, contacts and destinations.
- Retention: Settings > Telegram, "Keep Telegram logs (days)", 30 to 3650, default 365 (`operations.retention.telegram_days`, env `RETENTION_TELEGRAM_DAYS`). It applies to messages, posts and assistant conversations; webhook update ids are kept 7 days (see above).


## Closed lead retention (Spec 04 section 19)

- `php artisan leads:anonymise` runs every night at 04:25. It removes personal data (contact, tax ID, Telegram identity, free-text notes) from lost and disqualified leads closed more than `operations.retention.closed_leads_months` months ago (default 24, env `RETENTION_CLOSED_LEADS_MONTHS`, minimum 6). Company, need, source, score and status history stay.
- Check first with `php artisan leads:anonymise --dry-run`. The change is not reversible; restore from a backup if a period was set too short.
- The activity log is otherwise append-only; this job scrubs the personal fields of those leads in it on purpose.

## 7. Database schema: fresh install and migrations (one file per table, 2026-12-21)

Every table has its own migration in `database/migrations`, named after the table (`..._create_orders_table`). The files run in the order in which tables depend on each other. While the app is in development there are no `add_...` files: a change goes into the create file of its table, followed by `migrate:fresh`. The earlier migrations are only in the git history; a database created with them must be recreated with `migrate:fresh`, which deletes its data.

### Fresh install (MySQL 8.0.16+ or SQLite)

1. Create an empty schema: `create database crm character set utf8mb4 collate utf8mb4_unicode_ci;`.
2. Grant the app user `SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES` on that schema only.
3. `php artisan migrate --force`. This creates all tables and seeds the standard departments, reference lists and geo places.
4. Default administrator: set `ADMIN_NAME`, `ADMIN_EMAIL` and `ADMIN_PASSWORD` (8+ characters) in `.env`, run `php artisan db:seed --force`, then remove `ADMIN_PASSWORD` from `.env` and change the password after the first login. In production the seeder creates only this user, and only when no user has that e-mail; `php artisan crm:admin` resets a lost password.
5. Telegram bot (optional): set `TELEGRAM_BOT_TOKEN` (from @BotFather), `TELEGRAM_BOT_USERNAME` and `TELEGRAM_ADMIN_CHAT_ID` (Telegram id of the administrator or a group, for error alerts) in `.env`. The bot is on whenever the token is set, unless `TELEGRAM_ENABLED=false`. After `php artisan optimize`, open Administration > Settings > Telegram bot and press "Set webhook" (the site must be reachable over https). Values saved on that page win over `.env`.
6. Demo data (non-production only): the same `php artisan db:seed --force` creates demo users (password `password`), catalog, customers and documents.

### MySQL notes

- CHECK constraints are created on MySQL only (`App\Support\SchemaChecks`). SQLite skips them, so they are tested only by the MySQL CI job below.
- 1C identifiers (`external_id`, `onec_guid`, `*_snapshot_id`, `batch_id`, `event_id`, `request_id`, ...) are `ascii` / `ascii_general_ci` on MySQL. They are case-insensitive as before, and non-ASCII values are rejected in strict mode.
- Index and constraint names must stay at or under 64 characters. Pass an explicit name for composite indexes.
- Before renaming or dropping a column on MySQL, check generated columns (`information_schema.columns.generation_expression`) and `information_schema.check_constraints`. MySQL refuses the change with errors 3108 or 3959. Known generated columns: `contacts.primary_key`, `partners.crm_tax_key`, `agreements.active_order_key`, `catalog_visibility_rules.category_key` / `item_key`.
- After go-live, adding a FK to a large existing table rebuilds the table (ALGORITHM=COPY). Use a new nullable column plus `foreign_key_checks=0` with `ALGORITHM=INPLACE`; see `docs/db-review-2026-10-19.md` M-2.
- Deploy migrations in maintenance mode with workers and the scheduler stopped, and with `lock_wait_timeout` set low for the session.

### CI suggestion

Add a job that starts `mysql:8.0` (utf8mb4_unicode_ci, strict mode) and runs:

```
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=crm_test DB_USERNAME=root DB_PASSWORD=secret vendor/bin/phpunit
php artisan migrate:fresh --force && php artisan migrate:reset --force && php artisan migrate --force
```

`phpunit.xml` does not force `DB_CONNECTION`, so environment variables override the SQLite default.

### Rules for new migrations (from the first production deploy on)

- Baseline = the create-table files of 2026-12-21. Never edit them after the first production deploy; before that, only with a re-run of the SQLite + MySQL equivalence check.
- One new migration per change, dated after the last create-table file. Never edit a migration that has run on any shared database.
- Name files `YYYY_MM_DD_HHMMSS_<verb>_<what>.php` and indexes `<table>_<cols>_<index|unique>` (explicit short name if longer than 64).
- Follow docs/db-review-2026-10.md section 4.0: ASCII codes, restrict FKs on financial/audit data, CHECKs via `SchemaChecks`, generated-column uniques instead of partial uniques, no data backfills hidden in schema migrations without chunking.

## 8. AI assistant (Telegram, Claude API)

The assistant answers customers in Telegram from the knowledge base, the public locations and contacts, and the catalogue. Staff with a verified Telegram link can ask it about CRM data in their private chat with the bot. Settings are in `.env` (defaults in `config/assistant.php`); run `php artisan optimize` after a change. Admins can override the switches and limits on **AI assistant > Settings**; a value saved there wins over `.env` (the API key and model stay in `.env`).

| Setting | Default | Meaning |
|---|---|---|
| `ANTHROPIC_API_KEY` | empty | Key of the Claude API. **Without the key the assistant stays off**: the bot keeps working (leads, notifications), it just does not answer with AI. Keep the key only in `.env`. |
| `ANTHROPIC_MODEL` | `claude-opus-5-5` | Model used for replies. |
| `ASSISTANT_ENABLED` | `true` | Master switch. Set `false` to stop all AI replies at once without removing the key. |
| `ASSISTANT_DAILY_RUNS_LIMIT` | `1500` | Spend guard: AI replies to customers per day over all chats. When the limit is reached, no more replies are requested until the next day; messages are still stored. |
| `ASSISTANT_STAFF_DAILY_RUNS_LIMIT` | `300` | Spend guard for staff replies, counted separately from customers. |
| `ASSISTANT_SHARE_PRICES` | `false` | `true` lets the assistant tell catalogue sale prices. Stock is never told. |
| `ASSISTANT_REQUIRE_KNOWN_PHONE` | `true` | Private chat: the shared phone number must be known in the CRM; others get a manager. |
| `ASSISTANT_GROUP_TRIGGER` | `all` | `mention` = answer only @bot mentions and replies to the bot in groups. |
| `ASSISTANT_PAUSE_AFTER_STAFF_MINUTES` | `30` | After an employee writes in a group the assistant keeps quiet this long. |
| `ASSISTANT_GROUP_RATE_PER_HOUR` | `40` | Replies considered per group and hour. |
| `ASSISTANT_EFFORT`, `ASSISTANT_MAX_TOKENS`, `ASSISTANT_TIMEOUT` | `low`, `4000`, `25` | Thinking depth, reply size and seconds per Claude request. |
| `ASSISTANT_HISTORY_MESSAGES`, `ASSISTANT_CONVERSATION_IDLE_HOURS`, `ASSISTANT_KNOWLEDGE_MAX_CHARS` | `14`, `6`, `120000` | Conversation history sent, hours of silence that start a new conversation, knowledge-base text sent per request. |
| `ASSISTANT_STAFF_ENABLED`, `ASSISTANT_STAFF_RATE_PER_HOUR`, `ASSISTANT_STAFF_RATE_PER_DAY` | `true`, `30`, `120` | Staff assistant switch and questions per staff user. |
| `ASSISTANT_STAFF_RETENTION_DAYS` | `30` | Staff conversations are deleted this long after their last message (`assistant:prune-staff`). |
| `ASSISTANT_DRAFTS_DAILY_LIMIT`, `ASSISTANT_DRAFTS_PER_USER_PER_HOUR` | `30`, `10` | "Draft with AI" in the knowledge base: articles drafted per day (all users) and per user and hour. Separate from the reply limits. |

- A reply is generated by the web server right after it has answered the Telegram webhook (no queue worker needed for it).
- "Draft with AI" runs as a queued job on the `default` queue, so the queue must be drained (the scheduler does it every minute on shared hosting, `SCHEDULER_DRAIN_QUEUE=true`). The page shows "Writing..." until then. Drafts are never published automatically, and an article that still has a `[CHECK: ...]` gap cannot be published. If the bot is silent, check `storage/logs` first, then the key, `ASSISTANT_ENABLED` and the daily limit.
- `php artisan crm:prod-check` warns while `ASSISTANT_ENABLED` is on and the key is missing. Set the key, or `ASSISTANT_ENABLED=false` when the assistant is not used.
- In groups the assistant is switched on chat by chat: Sales > Telegram chats, column "Assistant".
- What it may say is kept in the sidebar section **AI assistant**: Knowledge base (only published articles), Unanswered questions, Locations and contacts (only public and active rows).
- Raise `ASSISTANT_DAILY_RUNS_LIMIT` only after checking the usage and cost in the Anthropic console.

## 9. Price checker devices

A price checker is a screen in the showroom that opens its own secret link; it has no login. Devices are managed in Catalog and prices > Price checkers > Devices, the look in Screen design.

- **Browser**: the device needs a current Chrome or Android System WebView (update both from the store before the first start). Old built-in browsers of cheap terminals may show a blank page.
- **Start page**: add the device, show its QR code, open the link on the device and set that activation link as the home page or kiosk page, in full screen. After a restart the device then comes back by itself.
- **The link is a secret**: anyone who has it sees item names and prices. Do not send it in chats or e-mail. If it leaks, or a device is lost or replaced, press **New QR code**: the old link stops working at once and the screen must be activated again. "Switch off" stops a device without deleting it.
- **Status**: the screen calls the CRM every 4 minutes. "Online" means it was seen within the last 12 minutes; "Offline" means no call for longer (power, Wi-Fi, browser closed); "Waiting for activation" means the link was never opened.
- The device must reach `APP_URL` over HTTPS from the showroom network.
