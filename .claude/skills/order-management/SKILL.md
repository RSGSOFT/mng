---
name: order-management
description: B2B order handling in the CRM — creating orders from accepted offers, confirmation, fulfillment/delivery tracking, invoicing hand-off, changes and cancellations.
---

# Order Management

## Creation
From an accepted offer (preferred) or manually by permitted roles. Copy line snapshots, parties, totals, payment/delivery terms. Link `offer_id`. One accepted offer → one order (idempotent).

## Statuses
new → confirmed → in_progress → partially_delivered → delivered → invoiced → closed | cancelled.
Define allowed transitions; log every change.

## Rules
- Confirmation checks stock/capacity and credit limit/payment terms.
- Reservations on confirm; release on cancel.
- Changes after confirmation go through an amendment (quantity, price, date) with approval and history; totals recomputed.
- Partial deliveries and partial invoicing supported; remaining qty tracked per line.
- Cancellation requires reason and reverses reservations.
- Invoice/payment integration is a hand-off: order exposes billable amounts, payment status (unpaid/partial/paid).

## Data to track
Order number, customer, owner, lines (ordered/delivered/invoiced qty), delivery address and date, payment terms, totals, documents, timeline.

## Edge cases
Backorders, price/tax change after offer, multi-warehouse, multi-currency, duplicate conversion, deleting an order that has an agreement (block, cancel instead).

## Metrics
Order value, fulfillment lead time, on-time delivery, cancellation rate, backlog by status.

## See also
`accounting-workflow` skill and Spec 06 (`docs/specs/06-orders-agreements-accounting.md`): payment schedule, holds, invoices, payments. The delivery note is the sales document where serialized items are registered by serial number (Spec 06 section 21).
