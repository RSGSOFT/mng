---
name: accounting-workflow
description: Order-to-cash accounting in this CRM — ACCOUNTANT role (operator) vs FINANCE (controller), agreements sent by the accountant, payment terms and schedules, proforma vs tax documents (Uzbekistan ESF), payment recording/allocation/void/refund rules, receivables and reminders, period lock, 1C pull-only reconciliation, segregation of duties and accountant checklists. Load for any invoice, payment, receivable, agreement-sending, 1C money exchange or accountant/finance permission question.
---

# Accounting workflow (order-to-cash)

Source of truth: `docs/specs/06-orders-agreements-accounting.md` (Spec 06). Spec 02 = 1C API (pull-only), Spec 05 = offers (`OfferToOrderPayload`), Spec 03 = departments/portal/attachments. Re-check the repo (enums, `config/permissions.php`, migrations) before relying on names below.

## Flow
```
Accepted offer ─OfferToOrderPayload─► Order (new→confirmed) ─► payment schedule ─► Agreement (accountant prepares + SENDS) ─► signed/active
      confirmed ─► proforma (prepayment) ─► payment recorded/allocated ─► fulfilment ─► delivery note (sales document, serials) ─► tax docs registered (ESF/act/waybill from 1C) ─► invoiced ─► paid ─► closed
Everything CRM-originated ─► onec_outbox ◄─ 1C polls + acks (GUIDs, posting status);  1C ─► POST /payments (bank/cash receipts)
```

## Roles
- `accountant` (operator, maker; ≡ `dept:finance:specialist`): prepares/sends agreements, verifies signed scans, issues proformas, registers tax documents, records and allocates payments, requests voids/refunds, works queues. Sees all orders/agreements/invoices/payments/customers; offers read-only only when linked to an order.
- `finance` (controller, checker; ≡ `dept:finance:head`, chief accountant): approves payments ≥ threshold, voids, refunds, invoice voids, payment-terms deviations; credit limits, hold overrides, period lock/reopen; publishes agreement templates.
- `stock_manager` (`dept:warehouse:specialist`) moves goods and registers serial numbers; never touches money. Sales draft orders/deliveries, never record payments. Admin = system only, no business rights.
- Department `finance` keeps its code; display name "Accounting & Finance".

## Segregation of duties (enforce in Actions, test as data providers)
- Approver ≠ recorder/requester (by user id, even if one person holds both grants).
- Sales: no payment record/allocate/void/approve; no schedule edits.
- Accountant: no price, discount, quantity or line changes; no self-approval; cannot sign for the company.
- Stock manager never records money; accountant never posts stock documents.
- 1C-sourced payments cannot be voided or edited in the CRM (book of record); only allocations change.

## Payment recording rules
- Money = integer minor units + ISO currency, BCMath, half-up; never float.
- Required: customer (null only for unmatched 1C payments), amount > 0, currency, paid_on (≤ today, open period), method (`bank_transfer` | `cash` | `card`), our bank account (bank/card), payer name (+ note if third party), reference number (bank/card), proof attachment above the proof threshold.
- Duplicate guard: same customer + amount + currency + reference + date → confirm dialog.
- ≥ threshold (default UZS 100 000 000.00 / USD 10 000 / EUR 10 000 / RUB 1 000 000) → `pending_approval`, not counted until approved.
- Statuses: pending_approval → recorded ("pending 1C", counted by default) → confirmed (1C ack) | onec_rejected | voided; rejected. 1C pushes arrive `confirmed`.
- **Immutable**: no update/delete of amount, currency, date, customer. Correction = void (reason, second-person approval, reversal entries) + new payment. Refund = separate outgoing payment against unallocated balance, always approved.
- Allocation: one payment → many orders (and their invoices) of the **same customer**; Σ ≤ amount; remainder = customer advance; deallocation = reversal row with reason; FIFO coverage of schedule items by due date.
- FX: payment currency ≠ order currency → store rate, rate date, source (CBU manual by default); `order_amount = round_half_up(amount × rate)`; FX gains/losses booked in 1C, not CRM.
- Every money mutation writes `accounting_entries` (append-only, signed minor units) in the same transaction as cached balances; nightly verification.
- Locked period: nothing recorded, allocated, voided or issued with a date in it; corrections dated in the open period; 1C pushes into locked periods accepted and flagged.

## Invoices (Uzbekistan)
- CRM issues **proforma** (счёт на оплату, `PF-`), "not a VAT invoice".
- Legal documents (счёт-фактура/ESF, акт, накладная/e-TTN) come from 1C/e-invoicing operator; CRM **registers** them (number, date, ESF ID/status, lines, scan). Provider (Didox, Faktura.uz, soliq.uz, 1C) is an open question; never assume.
- Lines snapshot `accountant_code`, `class_code` (IKPU/MXIK, 17 digits — format to be confirmed), `package_code`; missing codes → `off`/`warn`/`block` per setting (default warn). Fix codes on the item, then "refresh codes" on a draft; issued documents never change.
- Only registered tax documents move `invoiced_qty` (≤ delivered qty). Serialized lines reference delivery lines; serials print from there, never re-entered.

## Payment terms, receivables, reminders, holds
- Schedule per order: prepayment (gross × prepayment %, due confirm + 5 days), on-delivery (per posted delivery note, due + deferred days), milestones; Σ items = order gross (remainder on last item).
- Order payment status: unpaid / partially_paid / paid / overdue (overdue wins).
- Aging per currency (never summed across currencies): current, 1–30, 31–60, 61–90, 90+.
- Reminders: internal always (owner, accountant digest); customer reminders off until texts are approved; idempotent per schedule item + stage.
- Holds (flags, not statuses): credit_limit, overdue (> 30 days), prepayment_missing, agreement_unsigned, manual; overrides by finance/manager with reason.

## Agreements (accountant sends)
- Generate from order + published template version per locale (whitelist placeholders, escaped, sanitized HTML); variables frozen.
- Review when non-standard; approver ≠ preparer. Send = immutable rendered snapshot (sha256 per locale) + dispatches (portal, e-mail secure link with OTP, print via `DocumentRenderer::print`, `DocumentLanguage::resolve`).
- Track sent/viewed/downloaded (portal/link only, no pixels); remind unsigned after 5 days; customer upload ≠ signed — accountant verifies scan + signatories → signed → active; changes only via addendum; 90/60/30-day expiry reminders.

## 1C exchange (CRM never calls 1C)
- Outbox `onec_outbox` written in the same transaction; 1C polls `GET /outbox/pending?feed=orders|payments|warehouse` (runs start without cursor), acks `POST /outbox/ack` (`applied` / `already_applied` / `superseded` / `rejected`), may later send posting updates.
- Order events wait until the customer is `synced` (customer outbox, Spec 02).
- `POST /payments` from 1C: match by `crm_id` → GUID → exact fields (auto-link) → fuzzy = `possible_duplicate` (not counted) → new confirmed; unknown customer → unmatched queue. 1C wins on differences via correction entries; deletion mark → voided.
- Abilities: `orders:read`, `payments:read`, `payments:write`, `warehouse:read`.

## Accountant daily checklist
- [ ] Agreements to send (confirmed orders without sent agreement) — send in the customer's language
- [ ] Awaiting signature > 5 days — chase; verify uploaded scans
- [ ] Proformas to issue (prepayment due) and deliveries without registered tax documents (> 3 days)
- [ ] Payments from 1C: allocate unallocated, resolve possible duplicates and unmatched payers
- [ ] CRM-recorded payments still "pending 1C" > 1 day; outbox rejections
- [ ] Overdue list: owners informed; reminders sent where enabled
- [ ] Holds affecting shipments today

## Month-end checklist (finance locks)
- [ ] No `pending_approval` payments; no CRM payments of the period unacked by 1C
- [ ] No unacked outbox events for the period; outbox not stale
- [ ] Unallocated payments reviewed; ledger verification clean
- [ ] Receivables aging compared with 1C (official reconciliation statement from 1C)
- [ ] Lock period (finance); reopen only by finance head with reason

## Checklist before shipping an accounting change
- [ ] Transition maps tested (valid + invalid) for order, agreement, invoice, payment
- [ ] Money math: minor units, half-up, per-line rounding, Σ invariants, FX
- [ ] Immutability: no update/delete path for payments/allocations/entries (route + action enumeration test)
- [ ] SoD + permission matrix data-provider tests (incl. self-approval, admin denied)
- [ ] IDOR: same-customer allocation check, portal uuid 404s, sensitive fields hidden from sales
- [ ] Outbox event written in the same transaction; payload contains codes and GUIDs, no internal notes
- [ ] Translations uz/ru/en for every new key; prints via `DocumentRenderer`
