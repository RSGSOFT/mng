---
name: b2b-sales-workflow
description: End-to-end B2B sales process for this CRM — Items, Lead, Offer, Order, Agreement — with stage gates, statuses, handoffs and KPIs. Load first for any workflow, status or cross-entity question.
---

# B2B Sales Workflow

## Flow
```
Item catalog ─┐
Lead ──► Qualified ──► Offer ──► Accepted ──► Order ──► Agreement ──► Fulfilled/Renewed
```

## Stages, statuses and gates
| Entity | Typical statuses | Gate to next stage |
|---|---|---|
| Lead | new → contacted → qualified → (disqualified / lost) | Qualified: budget, authority, need, timeline known; company + contact linked |
| Offer | draft → pending_approval → sent → accepted / rejected / expired | Accepted by customer; discount approved; price valid |
| Order | new → confirmed → in_progress → delivered → invoiced → closed / cancelled | Confirmed from an accepted offer; stock/capacity checked |
| Agreement | draft → in_review → signed → active → expired / terminated / renewed | Signed by both parties; linked to order(s) |

The codebase is currently greenfield (Laravel 13 + Livewire 4, only `users`), so these are the baseline. Once enums/migrations exist, treat them as the source of truth and update this skill.

## Proposed baseline schema (build order)
1. `customers` (company: name, tax_id, address), `contacts` (customer_id, name, email, phone, role)
2. `categories`, `units`, `items` (sku, name, type, unit_id, category_id, base_price, currency, tax_rate, is_active), `price_lists`, `price_list_items`
3. `leads` (customer_id?, contact, source, status, owner_id, est_value, lost_reason)
4. `offers` + `offer_lines` (lead_id, number, status, currency, valid_until, version, totals; line = item snapshot)
5. `orders` + `order_lines` (offer_id unique, status, totals, delivered/invoiced qty)
6. `agreements` (order_id, number, status, starts_at, ends_at, signed_at, file)
7. `status_histories` (polymorphic: from, to, user_id, reason) and `activities`/notes for the timeline

Conventions: backed string Enums per status with `canTransitionTo()`, money as integer minor units + currency, soft deletes on catalog/customers, `owner_id` on sales entities, sequential numbering per entity.

## Handoff rules
- Lead → Offer: copy company, contact, needs; keep `lead_id` on the offer.
- Offer → Order: snapshot lines (item, qty, unit price, discount, tax, currency); keep `offer_id`. Later catalog price changes must not alter existing offers/orders.
- Order → Agreement: carry parties, scope, totals, payment and delivery terms; keep `order_id`.
- Converting is idempotent: one accepted offer yields one order; block duplicates.

## Cross-cutting requirements
- Status transitions are validated (allowed-transition map), logged (who/when/from/to), and permission-checked.
- Numbering: unique, sequential, human-readable per entity (e.g. LD-, OF-, OR-, AG-).
- Ownership: every record has an owner (sales rep) and visibility rules by role.
- Activity timeline, notes, attachments and reminders on each entity.
- Currency, tax/VAT, rounding applied consistently; totals recomputed server-side.

## KPIs to support
Lead→offer and offer→order conversion, sales cycle length, win/loss reasons, pipeline value by stage, average discount, offer expiry rate, order fulfillment time, agreement renewal rate.

## Checklist before shipping a workflow change
- [ ] Transition map updated and tested (valid + invalid)
- [ ] Data snapshot on conversion verified
- [ ] Permissions/policies updated
- [ ] Audit trail written
- [ ] Reports/filters still correct
- [ ] Migration safe for existing data
