# CRM admin UI templates

Reference templates for new staff pages in the CRM admin panel (Laravel 13, Livewire 4, Blade, Tailwind v4).
They copy what the real pages already do, so a new page looks and behaves like the rest of the panel.

**The real source of truth is `resources/views` and `resources/css/app.css`.** These files are a copy of
those patterns. If a template and a real page disagree, the real page wins: fix the template.
Never copy a template file over an existing app file.

## Files

| File | What it is | How to use |
|---|---|---|
| `tokens.css` | Mirror of the `@theme` tokens and component classes in `resources/css/app.css` | Look-up only. Do **not** paste: the tokens are already in the app |
| `layout-admin.blade.php` | Mirror of `layouts/app.blade.php` (silver sidebar, topbar, mobile off-canvas) | Look-up only. Pages use it via `#[Layout('layouts.app')]` |
| `page-list.blade.php` | List page: intro + create button, flash, filter bar, table, empty state, pagination | Copy to `livewire/{module}/index.blade.php` |
| `page-form.blade.php` | Create/edit form: error summary, section cards, lock hints, money input, line rows, live aside | Copy to `livewire/{module}/form.blade.php` |
| `page-detail.blade.php` | Detail page: header card (number, title, badges, actions, key facts), inline panel, tabs, line totals, activity | Copy to `livewire/{module}/show.blade.php` |
| `document-print.blade.php` | Printable A4 document rendered by `DocumentRenderer::print()` | Copy to `documents/{name}.blade.php` |
| `components/badge.blade.php` | Mirror of `<x-badge>` with its tone list | Look-up only |
| `components/status-badge.blade.php` | Domain status badge wrapper | Copy to `components/{module}/status-badge.blade.php` |
| `components/empty-state.blade.php` | Mirror of `<x-empty-state>` | Look-up only |
| `components/flash.blade.php` | Mirror of `<x-flash />`, plus the markup for the other inline alerts | Look-up only |
| `components/action-panel.blade.php` | Inline action panel (cancel with reason, assign) for detail pages | Paste into a show view |
| `components/modal.blade.php` | Modal dialog inside a small Livewire component (from `stock/serial-registration`) | Copy into a Livewire component view |
| `components/stepper.blade.php` | **Proposed, not in the panel.** Lead > Offer > Order > Agreement progress | Only with an approved spec |

Placeholder names in the templates: `widgets` (lang file, route prefix), `Widget` (model), `$widget`.
Replace all three. Template comments also show the matching Livewire class.

Removed because the panel does not have them: `button`, `card`, `input`, `table`, `alert` components.
The panel uses CSS classes for these instead (see below).

## Real building blocks to reuse

CSS classes (`resources/css/app.css`, the only custom classes):
`.btn` + `.btn-primary | .btn-secondary | .btn-dark | .btn-danger-outline` (+ `.btn-sm`),
`.form-label`, `.form-input` (inputs, selects, textareas), `.form-error`, `.card`, `.link`.

Blade components (`resources/views/components`):

| Component | Use |
|---|---|
| `<x-icon name="..." />` | Inline SVG icons. Names: dashboard, customers, items, leads, offers, orders, agreements, users, settings, accounting, invoices, receivables, menu, close, chevron-down, logout, plus, language, printer, lock, departments, clock, check, archive, sync, star, warning, catalog, contact. Add new paths there, not inline SVG in pages |
| `<x-badge tone icon>` | Status pill. Tones: `red`, `dark`, `silver`, `outline`, `danger-outline` |
| `<x-leads.status-badge>`, `<x-offers.status-badge>`, `<x-orders.status-badge>`, `<x-agreements.status-badge>` | Domain status badges (`$status->badge()` gives `[tone, icon]`) |
| `<x-accounting.payment-status :payment>`, `<x-sync-badge :status>`, `<x-offers.total :offer>` | Payment markers, 1C sync state, offer total or price range |
| `<x-flash />` | `session('status')` / `session('error')` messages |
| `<x-empty-state title description icon>` | Empty lists, tabs, timelines, no access |
| `<x-activity-log :entries>` | Change-log timeline (activity_log rows) |
| `<x-brand>`, `<x-nav-link>`, `<x-locale-switcher>`, `<x-print-language-picker>` | Shell only |

## Page anatomy (what every staff page does)

- Full-page Livewire component with `#[Layout('layouts.app')]`. `->title(__('module.title'))` sets the
  browser title **and** the topbar `<h1>`. So inside the page the record name is an `<h2>`, sections are `<h2>`/`<h3>`.
- Root `<div class="space-y-6">` (forms: `max-w-5xl space-y-6`).
- Order: back link (`link text-sm`, `&larr;`) or intro row with the create button, then `<x-flash />`,
  then state banners, then content cards.
- `mount()` authorizes (`viewAny`, `view`, `create`, `update`). Every action method authorizes again.
  Buttons and links sit under `@can` so users only see what they may do. Queries are scoped with `visibleTo()`.
- Sidebar entries come only from `config/navigation.php` (with `can`), labels in `lang/{uz,ru,en}/nav.php`.
- Links between pages use `route()` and `wire:navigate`. Print links open in a new tab (`target="_blank" rel="noopener"`).

## Patterns

- **List:** one `.card` holding the filter bar (`role="search"`, grid, `p-4 border-b`), the table and
  pagination. Search `wire:model.live.debounce.300ms`, selects `wire:model.live`, filters kept in the URL
  with `#[Url]`, `resetPage()` on change, a "Reset filters" button. Table wrapper
  `overflow-x-auto` + `wire:loading.class="opacity-60"`. Header row `bg-sidebar` uppercase xs; rows
  `hover:bg-brand-50/40` with `wire:key`; secondary columns `hidden md:table-cell`. Number column is a
  `font-mono` link. Empty state in a full-width cell.
- **Form:** `wire:submit="save" novalidate`, server validation only, `.form-error` under each field,
  error summary box at the top. Sections are `.card` with a header bar. Locked fields stay visible:
  `@disabled` plus a lock icon and hint. Money: `inputmode="decimal"` text input next to a currency select.
  Action row at the end: Cancel (secondary) then Save (primary, `wire:loading.attr="disabled"`).
- **Detail:** header card with `font-mono` number, `<h2>` name, badge row, action buttons, and a key
  facts `<dl>` (dt: `text-xs font-medium tracking-wide text-muted uppercase`; dd: `mt-1 text-ink`).
  Actions that need input open an inline action panel. Yes/no actions use `wire:confirm` with a translated
  text. Tabs are server-side (`$tab`, `role="tablist"`, active tab has a red underline + `aria-selected`).
- **Badges:** status = text + icon via the enum's `label()` and `badge()`. Extra markers (stale, overdue,
  hold) use `danger-outline` + icon next to the status.
- **Money and numbers:** formatted by the model (`$model->money($minor)->format()`), quantities with
  `\App\Support\Quantity::trimmed()`, right-aligned, `whitespace-nowrap tabular-nums`. Totals are a `<dl>`
  summary under the line table (net, VAT, bold total with a top rule). Never add up alternative options.
- **Dates:** `->translatedFormat(\App\Enums\Locale::current()->dateFormat())` (or `dateTimeFormat()`),
  `<time datetime="...">` in timelines.
- **Missing value:** an em dash `—`.
- **Modal:** only for large self-contained tasks (bulk entry, import). See `components/modal.blade.php`.
- **Documents:** see `document-print.blade.php`. Document language is separate from the UI language,
  labels from `lang/*/documents.php`, values through `$doc`, black and white only.

## Rule: translations (i18n)

- No literal user-facing text in Blade, PHP flash messages or validation messages. Use `__('area.key')`,
  `trans_choice()` for counts, enum `label()` methods for enum values.
- Add every key to all three files: `lang/uz/{area}.php`, `lang/ru/{area}.php`, `lang/en/{area}.php`.
  One file per module (`leads.php`, `orders.php`...). Shared words (save, cancel, search, status,
  reset_filters, actions, close, remove, archived, optional) are in `common.php`. Reuse them.
- Key shape: `{area}.fields.{field}`, `{area}.actions.{action}`, `{area}.panels.{panel}`,
  `{area}.filters.{filter}`, `{area}.sections.{section}`, `{area}.tabs.{tab}`, `{area}.empty`, `{area}.flash.{action}`.
- `aria-label`, `sr-only` text, `placeholder`, `title` and `wire:confirm` texts are translated too.
- Printed documents: only `documents.*` keys, rendered in the document language.

## Rule: Content Security Policy

Set in `App\Http\Middleware\SecurityHeaders`: per-request nonce, no `'unsafe-inline'` scripts,
no `'unsafe-eval'`.

- No inline `<script>` in page views and no `on*=""` handlers (`onclick`, `onchange`). Use Livewire
  (`wire:click`) or Alpine. The only inline script in the app is the nonce'd print button in `layouts/print`.
- Alpine is the CSP-safe build: keep `x-data`, `@click`, `:class` expressions simple (assign, toggle,
  compare). Anything larger goes into an `Alpine.data()` component in `resources/js/app.js`.
- An inline `<style>` block needs `nonce="{{ Vite::cspNonce() }}"`. `style=""` attributes are allowed
  (`style-src-attr 'unsafe-inline'`) but use them only for runtime values (swatches, computed sizes);
  everything else is Tailwind utilities.
- No external CDNs: scripts, styles, fonts and images are `'self'` (plus `data:` / `blob:` for images).
- Never output user data with `{!! !!}`. If unavoidable, escape every value with `e()` first.

## Rule: accessibility (WCAG 2.1 AA)

- Meaning is never colour alone: badges have text (and an icon), error rows also say why, checklist
  items have a check/close icon plus `sr-only` "done"/"missing" text.
- Contrast: use the tokens. Red text on white is `text-brand-700`; inside red alert boxes use
  `text-brand-800` on `bg-brand-50`. Never red text on the silver sidebar (3.25:1).
- Every control has a label: visible `.form-label`, or `sr-only` `<label>` in filter bars, or a translated
  `aria-label` for icon-only buttons.
- Focus ring comes from `:focus-visible` in `app.css` (2px red outline). Do not remove outlines.
- Landmarks and roles: `<header>`, `<section aria-labelledby>`, `<aside>`, `role="search"` on filter bars,
  `role="tablist"/"tab"/"tabpanel"` with `aria-selected` and `aria-controls`, `role="status"` / `role="alert"`
  on messages, `aria-live="polite"` on live helpers, `aria-current="page"` on active nav.
- Tables: `<th scope="col">`, an `sr-only` header for the actions column.
- Long text: `truncate` with a `max-w-*` in table cells, `break-words` in titles and `dd`, `whitespace-pre-line` for notes.

## States checklist

empty (`x-empty-state`) · loading (`wire:loading.class="opacity-60"` on lists, `wire:loading.attr="disabled"`
on submit buttons) · validation (`.form-error` + summary) · error flash (`session('error')`) · disabled /
locked (lock hint) · permission-denied (hidden action, 403 on the route, `icon="lock"` empty state for a
section) · archived / deleted-in-1C banners · long text · many rows (paginate with `config('crm.per_page')`).
