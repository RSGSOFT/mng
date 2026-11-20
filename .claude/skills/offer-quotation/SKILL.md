---
name: offer-quotation
description: Commercial offer/quote expertise for B2B CRM — line items, discounts, taxes, approvals, validity, versions, PDF/send, acceptance and conversion to order.
---

# Offers / Quotations

## Structure
Header: number, lead/customer, contact, owner, currency, validity date, payment & delivery terms, notes, status.
Lines: item snapshot (code, name, unit), qty, unit price, discount, tax, line total. Totals: subtotal, discount, tax, grand total — computed server-side.

## Statuses
draft → pending_approval → approved → sent → viewed → partially_selected → accepted | rejected | expired | superseded; cancelled (withdrawn by us). Open = sent/viewed/partially_selected. Full map: `docs/specs/05-offers.md` section 6.

## Alternative and optional items (Spec 05, mandatory rule)
- A line is **fixed** (no group), **optional** (group `kind=optional`, min 0, opt-in, never pre-selected) or an **alternative** (group `kind=alternative`, 2–6 options, default choose exactly 1; `min_select`/`max_select` per group). One engine: `offer_option_groups` + `offer_line_selections` (current) + `offer_selection_events` (append-only audit: who/when/channel/evidence).
- Each option: letter A–F (frozen at send), item snapshot, own qty/unit/price/discount/VAT, lead time, stock band, at most one `is_recommended` per group, customer-visible reason (`AlternativeReason`) and comparison attributes/notes; `internal_note` never shown.
- Totals never add alternatives together: fixed total + selected options; min–max range while choices are pending; recommended total; all computed server-side by `OfferCalculator` (per-line rounding). Approval checks the worst case (every option's discount).
- Accept is blocked until every group satisfies min/max. Conversion copies only fixed + selected lines to the order (with `offer_line_id`, option label); unselected options stay in offer history.
- Every customer surface (portal, public link + OTP, print/PDF in uz/ru/en) marks groups with text, not color: boxed "ALTERNATIVE — PLEASE CHOOSE ONE", option letters, tick boxes, "Recommended" word, "option prices are not added together" footnote, customer selection signature block.
- Revisions copy `stable_key`s; selections carry over when the same option still exists. Catalog analogues live in CRM-local `item_alternatives` (1C items stay read-only).

## Rules
- Discount limits by role; above threshold → manager/finance approval before `sent`.
- Validity: auto-expire after valid-until; extending creates a log entry.
- Versioning: edits after sent create a new version; keep history and mark the old one superseded.
- Sent offers are immutable except via revision.
- Acceptance records who/when/how (customer confirmation, signed PDF, e-sign).
- On accept → create order (one per offer) with line snapshot; link `offer_id`.

## Output
PDF/email template with company branding, terms, validity; track sent/viewed where possible.

## Edge cases
Mixed currencies, rounding differences between line and total, price list change mid-draft, partial acceptance (accept subset of lines), competing offers for one lead.

## Metrics
Win rate, average discount, time-to-send, time-to-decision, expired rate, value by owner/stage.
