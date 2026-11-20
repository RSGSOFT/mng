---
name: lead-management
description: B2B lead capture, qualification, scoring, pipeline and conversion to offers in the CRM. Use for lead forms, sources, assignment, statuses, follow-ups and reporting.
---

# Lead Management

## Capture
Sources: web form, manual entry, import, referral, campaign, call/email. Always store `source`, `campaign`, timestamps.
Dedupe on company name/tax ID, email, phone; offer merge instead of silent duplicates.

## Data
Company (name, industry, size, tax ID), contact(s) (role, email, phone), need/interest (items), estimated value, expected close date, owner, status, lost reason.

## Qualification (BANT / MEDDIC-lite)
Budget, Authority, Need, Timeline — captured as fields or checklist. Score leads (fit + engagement) to prioritize.

## Pipeline
new → contacted → qualified → converted (to offer) | disqualified | lost. Require a reason for disqualified/lost. Stale-lead alerts (no activity N days).

## Assignment & follow-up
Round-robin or rule-based assignment; tasks/reminders; activity log (calls, emails, meetings, notes).

## Conversion
"Create offer" from a qualified lead: prefill company, contact, interested items; mark lead converted and link `offer.lead_id`. Prevent converting twice.

## Metrics
Leads by source, response time, lead→qualified and lead→offer rates, lost reasons, owner workload.
