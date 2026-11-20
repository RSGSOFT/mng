---
name: agreement-contracts
description: Agreement/contract lifecycle for B2B CRM — drafting from orders, templates, review/approval, signing, active terms, renewals, expiry and termination.
---

# Agreements / Contracts

## Creation
Generate from an order (or framework agreement covering many orders). Use templates with variables: parties, scope/items, prices, payment terms, delivery, SLA, warranty, liability, term and renewal. Link `order_id` (and customer).

## Statuses
draft → in_review (legal/finance) → sent_for_signature → signed → active → expired | terminated | renewed.

## Rules
- Only signed agreements become active; signed documents are immutable — changes via addendum.
- Approval chain for non-standard terms (custom payment terms, high discount, liability caps).
- Store signed file, signers, dates, version; keep full history.
- Start/end dates drive reminders (e.g. 90/60/30 days before expiry) and auto-renew flags.
- Termination needs reason, date, notice period; downstream open orders handled explicitly.
- Framework agreement: price/terms apply to child orders; validate orders against agreement limits (value, validity).

## Compliance
Audit trail, access control on documents, retention policy, data privacy for counterparty details.

## Edge cases
Overlapping agreements, amendments mid-term, renewal with price change, order created after agreement expiry, multiple signatories, e-sign provider failures.

## Metrics
Time to signature, active contract value, upcoming renewals, renewal rate, churn by termination reason.

## See also
The ACCOUNTANT prepares and sends agreements and verifies signed scans; FINANCE/manager approve non-standard terms (Spec 06 Part B, `accounting-workflow` skill).
