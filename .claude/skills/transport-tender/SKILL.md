---
name: transport-tender
description: Workflow and checklist for announcing a transportation requirement as a transport tender (RFQ) in this CRM - imports into Uzbekistan and domestic/regional haulage. Lifecycle, mandatory RFQ fields, IMPORTANT NOTES (common mistakes), completeness-check rules (blocker/warning) and a bid-evaluation scorecard. Use when creating, reviewing or building the transport type of the Tender engine (Spec 03).
---

# Transport Tender (Transportation RFQ)

Owner: Import & Transportation (Logistics) department. Engine: generic `tenders` with `type = transport` (Spec 03, section 6). Bidders: carriers/forwarders (`counterparties.is_carrier`) via the partner portal. Domain advisor: `.claude/agents/logistics.md`.

## 1. Lifecycle

```
draft ─► pending_approval ─► approved ─► published ──(Q&A window until clarification_deadline_at)──► closed (bids_due_at, bids opened)
  ▲            │ reject (comment)                │ addendum (may extend deadline)                          │
  └────────────┘                                 ▼                                                         ▼
                                             cancelled ◄──────────────────────────────────────────── evaluation ─► award_pending_approval ─► awarded
                                                                                                                                        │
                                              completed ◄── in_execution (shipment tracking) ◄── contracted (transport order / contract) ◄┘
                                                   └─► claims (open/settled; tender stays completed, claims tracked on the shipment)
```

| Step | Who | What happens | Exit gate |
|---|---|---|---|
| 1. Request | Any internal user (often Sales for a customer order, Purchase for a supplier order) | Creates a transport request (draft tender), links source order/PO | Requester filled cargo + dates |
| 2. Draft | Logistics specialist (owner) | Completes all RFQ fields (section 2), selects invitees (min 3), criteria/weights | Completeness check: 0 blockers |
| 3. Internal approval | Logistics head (≤ threshold), + manager (> threshold) | Reviews scope, budget (internal only), invitees, criteria | Approved, or rejected with comment back to draft |
| 4. Publish | Owner | Invitations sent through the portal (email/Telegram notification), notice printable in invitee language | `published_at` set; deadlines locked unless addendum |
| 5. Clarifications | Bidders ask; owner answers | Answers published to **all** invitees anonymised; material change → addendum, deadline extended if < 48 h remain | `clarification_deadline_at` passed |
| 6. Bids | Bidders | Submit/revise sealed bids until `bids_due_at` (server time, shown in Asia/Tashkent UTC+5); late = rejected | Deadline reached → system closes |
| 7. Opening | System (logged) | Bids unsealed at deadline; bidders get receipts with hash | `opened_at` set |
| 8. Evaluation | Evaluation committee (≥ 2 for > threshold, conflict-of-interest declared) | Knock-outs, landed-cost model, scores (section 5); clarifications on bids only via portal | Recommended bid per lot + justification |
| 9. Award | Owner proposes; head/manager/finance approve per threshold | Winner notified, others get regret notice; award may be per lot | Winner accepts in portal within N hours (default 24 h) else next-ranked |
| 10. Contract / transport order | Owner + finance | Transport order (or contract for long-term lanes) generated from the award snapshot | Signed/accepted order |
| 11. Execution | Carrier (portal) + logistics | Vehicle/driver data ≥ 24-48 h before loading, milestones (loaded, departed, border in/out, customs, arrived, unloaded), documents uploaded | Delivered, POD + CMR with no remarks |
| 12. Closing / claims | Logistics + finance | Downtime/demurrage reconciled, invoice matched to award, carrier scored; claims opened within time bars | Tender `completed`; claims tracked to settlement |

Re-tender: no valid bids, all over budget or winner declines and no runner-up → `cancelled` (reason) and "Re-tender" copies it to a new draft (`parent_tender_id`, round + 1).

## 2. Fields a transport RFQ must contain

R = required to publish (blocker if empty), C = required when the condition applies, W = warning if empty.

### 2.1 Tender header
| Field | Rule | Notes |
|---|---|---|
| Title, number (TT-YYYY-NNNN), department, owner/contact person (name, phone, email, language) | R | Contact is the only channel; external contact data of the shipper shared after award only |
| Language of the notice | R | uz / ru / en; content entered in one language, labels printed in the invitee's language |
| Source links: customer order(s), purchase order(s), supplier | W | Lets sales see ETA; checks Incoterm consistency |
| Tender type: spot (one shipment) / lane contract (period, volume) | R | Lane contract: period, estimated shipments/month, rate validity, fuel adjustment formula |
| Clarification deadline, bids due (date-time, UTC+5 shown), bid validity (days) | R | Min publish→due: 3 working days (1 for urgent with justification); clarification ≤ due − 24 h |
| Currency(ies) accepted, evaluation currency, FX basis | R | Default: USD/UZS accepted, evaluation in UZS at CBU rate on closing date |
| Payment terms | R | E.g. 100% within 15 days after delivery and original CMR; prepayment % if any |
| Evaluation criteria and weights (sum 100%), knock-out requirements | R | Section 5 |
| Incumbent info | W | Is there an incumbent; is it disclosed (default: not disclosed); incumbent rate internal only |
| Penalties / SLA | W | Late pickup/delivery penalty per day (e.g. % of freight, cap), no-show penalty, tracking update frequency |
| Confidentiality / NDA | R (yes/no) | Default yes: tender data confidential, no subcontracting without written consent |
| Communications rule | R (fixed text) | All questions and bids only via the portal; side contacts may lead to disqualification |
| Internal budget / target rate | internal only | Never printed or shown to bidders |

### 2.2 Per lot (lane / shipment)
| Group | Field | Rule |
|---|---|---|
| Route | Origin: country, city, full address, postcode, coordinates (lat/lng), site contact (after award), working hours | R |
| | Destination: same | R |
| | Border crossing(s): required / preferred / carrier's choice (stated in bid) | R for cross-border |
| | Customs clearance place: at border / inland post or terminal (name) | R for import |
| | Transit restrictions: countries to avoid, sanctions review done (checkbox) | R for cross-border |
| Dates | Cargo readiness date | R |
| | Pickup window (from–to) and required delivery window / latest arrival | R |
| | Max transit days (clock: loading completed → arrival at customs/destination) | W |
| Mode & equipment | Mode: road / rail / sea / air / multimodal | R |
| | Load type: FTL / LTL-groupage / FCL / LCL / wagon / ULD | R |
| | Vehicle/equipment type (tent 82-92 m3, mega, reefer, 20DC/40HC, lowbed, wagon type...), number of units | R |
| | Transshipment allowed? (yes/no) | R (tri-state: must be answered) |
| | Partial shipments / consolidation with others' cargo allowed? | R |
| Cargo | Description (plain language, as on invoice) | R |
| | HS code(s), min 6 digits (10 for broker quotes) per cargo line | R for cross-border |
| | Gross weight kg, net weight kg, volume m3 | R |
| | Packages: count, type (pallet, crate, box, bag, bulk), pallet type and count, dimensions L×W×H per package type, max piece weight | R |
| | Stackable? Max stack, floor load | R |
| | Cargo value + currency (for insurance and liability) | R |
| | Dangerous goods: yes/no; if yes UN no., class, packing group, proper shipping name, quantity, MSDS | R / C |
| | Temperature controlled: yes/no; range °C, continuous/cycle, pre-cooling, logger | R / C |
| | Oversize/heavy: yes/no; dimensions/weight per piece, permits/escort by whom | R / C |
| | Fragile/high value/special handling notes | W |
| Handling | Loading method (rear/side/top) and equipment at origin (forklift, crane, ramp, none), who loads/secures | R |
| | Unloading method and equipment at destination, who unloads | R |
| | Free time: loading hours, customs hours (border/destination), unloading hours | R |
| | Downtime / demurrage rate per truck per day: requested in the bid (mandatory bid field) | R |
| | Containers: line/SOC-COC, free days demurrage/detention, empty return location, deposit | C (container) |
| Responsibility | Incoterm 2020 + named place of the purchase contract | R |
| | Export clearance by (shipper/seller, carrier, our broker) | R for cross-border |
| | Import clearance by + importer of record | R for import |
| | Who pays: duties/VAT/excise, customs fees, broker, СВХ/temporary storage and terminal charges, port/THC, inspection costs | R |
| | Insurance: by carrier / by us / by seller / none; insured value; cover (ICC A) | R |
| Documents | Required documents list and who issues each (CMR, TIR, invoice, packing list, BL/AWB/SMGS, certificate of origin CT-1/Form A, phyto/vet/quality/conformity certificates, export declaration, DGD/MSDS, insurance certificate) | R |
| | Driver & vehicle documents required (ADR certificate, ATP, permits, visas, CMR insurance, GPS link) | R |
| | Tracking: GPS link / status updates frequency / milestones | W |

### 2.3 Bid form (what every bidder must return per lot)
All-in price and breakdown by charge code with basis and "included / not included / n.a.": freight, fuel surcharge, border/permit fees, terminal/СВХ, customs brokerage, insurance, documentation, other. Plus: currency, transit days, proposed route and border crossing, vehicle type offered, free time accepted, downtime rate per day, earliest pickup date, payment terms accepted (or counter), validity, exceptions/deviations, subcontracting (yes/no + who), insurance certificate.

## 3. IMPORTANT NOTES checklist (common mistakes)

Use this list for every review. B = blocker for publishing, W = warning (publish only with a justification comment).

| # | Check | Level | Why it matters |
|---|---|---|---|
| N1 | HS code present for every cargo line (cross-border) | B | Broker cost, permits, certificates, duty preference all depend on it |
| N2 | Incoterm stated with named place and version, consistent with the purchase contract and tender scope; no FOB/CFR/CIF for road/containers inland | B | Wrong Incoterm = paying twice or no one booking the leg |
| N3 | Who pays customs duties, VAT, customs fees, broker, СВХ/terminal, port charges, inspection | B | Most frequent source of post-award disputes |
| N4 | Free loading/customs/unloading time + downtime rate per day | B (rate in bid) / W (free time) | Demurrage invoices often exceed savings in freight |
| N5 | Partial loads / groupage / consolidation allowed? | B | LTL bids are not comparable with FTL; delivery time differs |
| N6 | Transshipment allowed? (rail CN/KZ gauge change is unavoidable: state it) | B | Damage risk, transit time, customs seal issues |
| N7 | Insurance: who insures, value, cover; cargo value/kg > CMR limit (8.33 SDR/kg) → cargo insurance needed | B | Carrier liability alone rarely covers the cargo |
| N8 | Driver and vehicle documents required (permits for all transit countries, ADR/ATP, visas, CMR insurance) | B | Truck stuck at a border = missed delivery |
| N9 | Empty container return location, free days, deposit (containers) | B (if container) | Detention charges accumulate unnoticed |
| N10 | Force majeure and exclusions defined (border closures, weather, sanctions changes) and how costs are shared | W | Central Asian borders close unexpectedly |
| N11 | Communications through the platform only (fixed clause) | B | Fairness, audit trail, sealed bids |
| N12 | Dates realistic: readiness ≤ pickup window; delivery window ≥ pickup + realistic transit; deadline ≥ 3 working days | B | Unrealistic dates produce padded prices or no-shows |
| N13 | DG/temperature/oversize flags answered and details complete | B | Wrong equipment or refused cargo |
| N14 | Weight, volume, packages and dimensions consistent (volume vs pallets vs vehicle capacity; weight within legal axle/gross limits ~40 t gross) | B | Overweight fines, second truck needed |
| N15 | Border crossing / route restrictions and sanctions screening (origin, goods, carrier nationality, transit countries) | B | Seizure, fines, banking issues |
| N16 | Required documents list with issuer for each | B | Clearance delays |
| N17 | Payment terms and currency stated; prepayment justified | B | Carriers price risk into rates |
| N18 | At least 3 qualified invitees, or single-source justification | W (B by policy above threshold) | Competition and compliance |
| N19 | Penalties/SLA and tracking requirements | W | Enforceability |
| N20 | Lane contract: fuel adjustment formula, volume commitment (none/indicative/firm), rate validity | B (lane contract) | Prevents mid-contract repricing disputes |
| N21 | Loading/unloading equipment and who loads/secures cargo | B | Carrier brings wrong truck (side vs rear loading) |
| N22 | Claims procedure and time bars referenced (CMR 7/21 days notice, 1-year time bar) | W | Lost claims |
| N23 | Budget/target rate and incumbent rate not exposed in bidder-visible fields | B | Bid manipulation |
| N24 | Contact person and working hours at origin/destination (shared after award) | W | Truck waits at gate |

The CRM `TenderCompletenessChecker` (Spec 03, BR-T.6) implements these codes 1:1 (N1..N24, plus N25..N27 for PO-sourced tenders, section 7) so reviews and the system speak the same language.

## 4. Notice "Important conditions" block (template)

```
1. All questions, clarifications and bids are accepted only through the CRM partner portal.
   Answers are published to all invited participants. Deadline for questions: <date time UTC+5>.
2. Bids due: <date time UTC+5>. Late bids are not accepted. Bids are sealed until the deadline.
3. Prices: all-in per <basis> in <currency>, with the breakdown requested in the bid form.
   Any charge not listed is deemed included.
4. Incoterms 2020: <term, named place>. Export clearance: <party>. Import clearance: <party>.
   Duties, VAT, customs fees, temporary storage and terminal charges are paid by <party>.
5. Free time: loading <h>, customs <h>, unloading <h>. Downtime beyond free time: rate stated in bid.
6. Transshipment: <allowed / not allowed>. Partial shipments/groupage: <allowed / not allowed>.
7. Insurance: <party> insures for <value, cover>. Carrier provides a valid CMR liability insurance certificate.
8. The carrier provides vehicle, trailer and driver details at least <48> h before loading, and all
   permits and documents for every transit country.
9. Subcontracting only with our written consent. Tender information is confidential.
10. Penalties: <late pickup/delivery terms>. Claims per CMR (or applicable convention).
11. Force majeure: <clause or reference to contract>.
```

## 5. Bid evaluation scorecard

Knock-outs (pass/fail, before scoring): bid on time; all mandatory bid fields filled; validity ≥ required; qualified counterparty (documents valid, not suspended); equipment and route compliant; insurance certificate valid; accepts communications/confidentiality terms.

Landed-cost model per lot (evaluation currency, FX fixed on the tender):
```
total = freight + surcharges + border/permits + terminal/СВХ + brokerage + insurance + documents
      + expected_downtime_days × downtime_rate
      + prepayment_amount × cost_of_capital × prepay_days / 365
      + cargo_value × carrying_rate × transit_days / 365
"not included" components are filled with the owner's estimate (marked as estimate), never zero.
```

| Criterion | Default weight | Scoring (0-10) |
|---|---|---|
| Total landed/logistics cost | 50% | auto: 10 × lowest_total / bid_total |
| Transit time | 15% | auto: 10 × fastest_days / bid_days |
| Reliability (carrier score: on-time %, claims, responsiveness) | 15% | from counterparty rating; new carrier = 5 |
| Equipment/route compliance and tracking | 10% | manual, evaluator average |
| Payment terms | 10% | auto: post-payment days vs requested; prepayment reduces |

Scorecard table (one per lot):

| Bidder | Knock-out | Total cost (UZS) | Cost score | Transit days | Time score | Reliability | Compliance | Payment | Weighted total | Rank | Notes/deviations |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Carrier A | pass | | | | | | | | | | |

Rules: weights are fixed at publishing (changing them after opening is forbidden); every evaluator scores manual criteria independently and declares no conflict of interest; recommending a bid that is not rank 1 requires a written justification and the next approval level; ties broken by lower total cost, then earlier submission.

## 6. After award: execution and closing checklist
- [ ] Transport order generated from the award snapshot (price, terms, free time, rates); carrier accepted in portal
- [ ] Vehicle/trailer plates, driver name/passport/phone, container no. received ≥ 24-48 h before loading
- [ ] Shipper informed (pickup ref, docs ready); pre-arrival customs information submitted
- [ ] Milestones: loaded (photos, seal no.), departed, border in/out, customs arrived/cleared, arrived, unloaded (POD)
- [ ] Downtime logged with timestamps from both sides; demurrage agreed before invoice
- [ ] Invoice matched to award (3-way: award, POD/CMR, invoice); extra charges approved
- [ ] Carrier scored (on time, damage, communication, documents)
- [ ] Claims opened within time bars with evidence; status tracked to settlement

## 7. Import PO → transport tender → CEO comparison report (Spec 08)

Full design: `docs/specs/08-import-purchase-transport-flow.md`.
- Purchase registers the supplier PO (Incoterm + named place, pickup location, readiness date, HS code / weight / volume / packages per line). "Create transport tender" appears only when the Incoterm leaves a leg to us (EXW/FCA/FAS/FOB main carriage; CPT/CIP/CFR/CIF on-carriage; DAP/DPU to border delivery leg) and prefills route, cargo, value, dates, documents.
- HS code (TN VED, 10 digits) is NOT `class_code` (IKPU/MXIK for e-invoices); never substitute.
- Bid intake channels (user decision): (1) employee-entered bid with mandatory evidence (received via email/phone/Telegram/WhatsApp/meeting + time + file or call note), (2) unique bid link `/bid/{token}` per invitation (256-bit, hashed, revocable, OTP verification default ON), (3) optional partner portal. Same bid form, versions and sealing for all; an enterer sees only bids they entered before opening and cannot approve the award; late entry only if evidence time ≤ deadline + purchase head override.
- Bid = variants (road/rail...) × charge lines (freight, fuel, border_permits, terminal_storage, customs_brokerage, insurance, loading, unloading, documents, escort_permits_special, other) with included / not_included / n.a. Normalise with the tender's payer matrix: buyer-scope not_included → owner estimate (flag); seller-scope charge quoted → excluded + double-payment flag.
- Comparison report = frozen snapshot (FX = CBU rate of closing date, weights, flags F1–F17, sensitivity FX ±5% and delay cost, savings vs budget / last lane / 12-month median), printable uz/ru/en via DocumentRenderer, CSV formula-safe.
- Decision: purchase head (L1) for clean cases ≤ 60 000 000 UZS (default); CEO (`dept:management:head` or delegate) above, for non-rank-1, < 2 valid bids, > budget + 10% or late-entered bids. Approve / approve non-lowest (justification) / best-and-final round / return / reject all; OTP or password step-up; append-only decision record.

Additional completeness codes for PO-sourced tenders (all W): **N25** cargo weights/volumes from master data or manual entry instead of the supplier packing list; **N26** required delivery later than the linked customer order promise date; **N27** no internal budget/target rate.
