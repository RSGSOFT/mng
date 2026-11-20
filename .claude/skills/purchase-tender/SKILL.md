---
name: purchase-tender
description: Workflow and checklist for procurement (purchase) tenders of goods and services in this CRM - choosing RFQ vs RFP vs auction, item specifications, quantities, delivery terms, supplier qualification, evaluation, award and the purchase-order hand-off to 1C. Use when creating, reviewing or building the purchase type of the Tender engine (Spec 03).
---

# Purchase Tender (Procurement)

Owner: Purchase department. Engine: generic `tenders` with `type = purchase` (Spec 03). Bidders: suppliers (`counterparties.is_supplier`) via the partner portal. Lifecycle and statuses are identical to `transport-tender` section 1 (draft → pending_approval → approved → published → closed → evaluation → award_pending_approval → awarded → contracted → in_execution → completed | cancelled). If the purchase involves import logistics, load `transport-tender` and consult the `logistics` agent.

## 1. Choose the method
| Method | Use when | Evaluation | CRM support |
|---|---|---|---|
| RFQ (request for quotation) | Spec is fully defined, comparable items (catalog goods, spare parts, consumables) | Lowest compliant total cost, or light weighting | Phase 1 |
| RFP (request for proposal) | Solution/service varies (equipment with installation, IT, services, projects) | Weighted: technical (two-envelope option: technical opened and scored first, then price) | Phase 1 (single envelope); two-envelope later |
| Reverse auction | Commodity, ≥ 3 qualified suppliers, price is the only differentiator | Live price, ranking visible, auto-extension | Roadmap |
| Single source | Proprietary/OEM, emergency, framework call-off | Price check vs history | Record with justification + manager approval |

## 2. Fields a purchase RFQ/RFP must contain
| Group | Field | Rule |
|---|---|---|
| Header | Title, number (PT-YYYY-NNNN), method, department, owner/contact, notice language | R |
| | Deadlines: clarification, bids due (UTC+5 shown), bid validity days | R |
| | Currencies accepted, evaluation currency and FX basis | R |
| | Payment terms requested (e.g. 30 days after delivery; LC; prepayment cap) | R |
| | Evaluation criteria + weights (sum 100%), knock-outs | R |
| | Confidentiality/NDA, communications via portal only | R |
| | Internal budget, last purchase price, incumbent supplier | internal only |
| Lines (per lot) | Item from 1C catalog (SKU, name snapshot) or free-text spec; unit (1C unit code) | R |
| | Quantity (decimal per unit precision), delivery schedule (single / call-offs / dates) | R |
| | Technical specification, standards, drawings/attachments, brand/model or "or equivalent", alternatives allowed? | R |
| | Packaging/marking/labelling (language, barcodes), shelf life on delivery | W |
| | Warranty, after-sales service, spare parts availability, training/installation | W (R for equipment) |
| | Required certificates (conformity, origin CT-1/Form A for duty preference, quality, sanitary) | R for import |
| Delivery | Incoterm 2020 + named place (prefer FCA/CPT/CIP for road/rail; DAP to our warehouse when supplier delivers) | R |
| | Delivery address/warehouse, required delivery date or lead time, partial deliveries allowed? | R |
| | HS code (imports), country of origin requested in bid | R for import |
| Commercial | Price basis (unit price, discounts, volume breaks), price validity, price adjustment rules (for frameworks) | R |
| | Penalties for late delivery/non-conformity, acceptance/inspection procedure | W |

Bid form per line: unit price, currency, quantity offered, offered item (brand/model/article), compliance yes/no + deviations, lead time days, Incoterm/place offered (if different → normalized by logistics cost estimate), country of origin, warranty, validity. Totals computed server-side (integer minor units, half-up rounding per line).

## 3. IMPORTANT NOTES checklist
| # | Check | Level |
|---|---|---|
| P1 | Spec unambiguous and measurable; "or equivalent" criteria defined | B |
| P2 | Quantities and units match 1C units; precision respected | B |
| P3 | Incoterm + named place; if supplier offers a different Incoterm, add our logistics cost estimate (from Logistics) before comparing | B |
| P4 | Required certificates/documents listed (incl. origin certificate for duty preference) | B (imports) |
| P5 | Payment terms; prepayment above policy needs finance approval and supplier qualification | B |
| P6 | Budget/last price/incumbent not visible to bidders | B |
| P7 | ≥ 3 qualified invitees or single-source justification | W (B above threshold) |
| P8 | Warranty/service/spare parts for equipment | W |
| P9 | Delivery dates aligned with the linked customer order promise date | W |
| P10 | Communications through the platform only; sealed until deadline | B |

## 4. Supplier qualification
Registration/tax documents, bank details matching the legal entity, references, certificates (ISO, dealer/OEM authorization), financial stability, sanctions screening, production capacity/lead times, quality history (rejections), payment terms history. Statuses: `prospect → pending_qualification → qualified → suspended | blacklisted` (Spec 03). Re-qualify yearly or when a document expires.

## 5. Evaluation
Knock-outs: on time, complete, compliant spec (or accepted deviation), qualified, validity.
Default RFQ weights: total cost of ownership 70% (price + logistics to our warehouse + duties if origin differs + payment financing cost + warranty/service cost), lead time 15%, supplier rating 15%. RFP: technical 40-60% / commercial 40-60% as set per tender. Split award per lot or per line allowed only if announced in the notice. Non-lowest award needs written justification and next approval level.

## 6. Award and PO hand-off
1. Award approved per thresholds → winner accepts in portal; regret notices to others.
2. A purchase order is created from the award snapshot (lines, prices, currency, Incoterm, payment terms, delivery dates); number PO-YYYY-NNNN in CRM.
3. 1C hand-off (roadmap, same integration pattern as Spec 02): push "Заказ поставщику" (supplier order) with counterparty GUID, item GUIDs, price, currency, contract; store 1C GUID/number on the PO. Phase 1: buyer enters the 1C document number manually.
4. If the Incoterm leaves transport to us → create a linked transport tender (prefilled cargo, origin, readiness date, HS codes, value).
5. Track delivery vs PO (received qty from 1C receipts, roadmap); score supplier on close.

## 7. Metrics
Savings vs budget and vs last price, bids per tender (target ≥ 3), cycle time publish → award, % awards to non-lowest bidder (with justification), supplier on-time delivery and rejection rate.
