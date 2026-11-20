---
name: item-catalog
description: Product/service catalog expertise for B2B CRM — items, categories, units, SKUs, the single sale/purchase price, stock with cost, accounting codes and tax. Use when designing or changing items and how they feed offers and orders.
---

# Item Catalog

## Item model essentials
- Identity: SKU/code (unique), name, description, category, type (product / service / bundle), active flag.
- Commercial (this CRM, rev. 4): **one sale (out) price and one purchase (in) price per item**, each with a currency, in integer minor units, both from 1C; `prices_include_vat` for the sale price; unit of measure, tax/VAT rate, min order qty, step; accounting codes (`accountant_code`, IKPU `class_code`, `package_code`) and `is_serialized`.
- Inventory: stock on hand, reserved, available per warehouse, plus **stock cost** per row; stock cost price = weighted average (Σcost/Σqty); cost basis = stock cost price, else purchase price.
- Attributes/variants, images, documents (datasheets).

## Pricing
- No price lists, customer prices, tiers or dated prices (business decision, Spec 01/02 rev. 4). `App\Services\Pricing\ItemPricing::salePrice()` is the only lookup; no FX conversion.
- Discounts: line % or manual price below the sale price, with max-discount limits per role and approval above threshold; any line below its cost basis needs manager approval (Spec 05).
- Store money as decimals/integers with currency; round at defined points (line, then total).

## Rules
- Offer/order lines **snapshot** item name, price, unit, tax; never reference live price after creation.
- Deactivating an item must not break historical documents; use soft deletes/archiving.
- Bundles expand to component lines or stay as one line with defined stock behavior — decide and document.
- Unit conversion explicit; quantities allow decimals only where the unit permits.

## Edge cases
Out-of-stock quoting, price changes while an offer is open, item without a sale price or in another currency, missing stock cost, negative stock with cost, mixed currencies in one offer, zero-price/free items, import of large catalogs (CSV/Excel with validation and dry-run).
