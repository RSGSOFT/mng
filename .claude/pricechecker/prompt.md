Build a "price checker" for a retail showroom: a full-screen web page for a 10-inch
display with a barcode scanner, where a customer scans an item and sees its price.

Stack: Laravel 13, Livewire 4, Alpine.js, Tailwind. Follow the existing conventions of
the project. Write feature tests for everything below.

1. DEVICES AND ACCESS
- A device has no login. Each device has its own secret link: /price-checker/{token},
  where the token is 32 random letters and digits.
- Store the SHA-256 hash of the token for lookup, plus an encrypted copy so the admin
  can show the QR code again. Never expose either in JSON.
- A wrong, replaced or switched-off token returns 404 on first load. A screen that is
  already open changes to a "This screen is switched off" state on its next call and
  shows no item data any more.
- Throttle the page route. Limit lookups to 90 per minute per device; over the limit,
  ignore the scan silently.
- Record activation (first call), last seen time and last IP, written at most once a
  minute. The screen sends a heartbeat every 4 minutes.
- Device status: off (switched off), waiting (link never opened), online (seen in the
  last 12 minutes), offline.

2. THE SCREEN
- The scanner acts as a keyboard: it types the code and presses Enter. Keep one input
  focused at all times, with no on-screen keyboard (inputmode="none"), max 100 chars.
- States: idle, found, missing, off.
  - idle: headline "Scan the barcode to see the price", a hint, and "Need help? Ask a
    consultant."
  - found: the item card (below).
  - missing: "Item not found. Scan again or ask a consultant."
- A result returns to idle by itself after a set number of seconds (default 15), with
  a visible countdown, or on tap. A new scan replaces the result and restarts the
  countdown.
- Languages: Uzbek, Russian, English, with switch buttons on the screen.
- The layout scales to any display size and works both landscape and portrait
  (reference size 1280 x 800).

3. FINDING THE ITEM
- Only sellable items are shown.
- Match the scanned code exactly against the item's barcode, its additional barcodes
  (including those imported from 1C), SKU and article. A barcode match wins.
- If nothing matches, treat the code as a serial number (normalised) and show the item
  of that serial, if it is sellable.
- Empty codes and codes longer than 100 characters find nothing.

4. THE ITEM CARD
- Name, category, SKU, barcode, picture, sale price, unit, VAT note, stock note.
- Price: digits in groups of three separated by a non-breaking space, decimals only
  when they are not zero, then the currency (UZS). If the item has no price, show "Ask
  a consultant for the price".
- VAT note: "VAT included" or "VAT not included"; nothing for VAT-exempt items.
- Stock: only "In stock" or "Not in stock now", from quantity minus reserved across
  all warehouses. Never show the amount.
- Barcode shown: the scanned code if it is one of the item's barcodes, else the item's
  print barcode.
- Pictures come from a private disk through a route that checks the device token:
  /price-checker/{token}/image/{image}.
- Never show cost, purchase price, supplier, or per-warehouse quantities.

5. ADMIN: SETTINGS > PRICE CHECKERS (one permission: managePriceCheckers)
- List devices with name, location, status and last seen.
- Add a device, then show its QR code and link with the steps: scan the QR code with
  the device, or type the link; set the page as the kiosk/home page in full screen.
- Actions: show/hide QR code, copy link, issue a new QR code (the old one stops working
  at once, with a confirmation), switch off/on, delete (with a confirmation).
- Warn: anyone with the link can see item names and prices; if it leaks, issue a new
  QR code.

6. ADMIN: SETTINGS > PRICE CHECKER DESIGN (one design for all devices)
- Five colours as hex values: screen background, item card, text on background, price,
  accent. Three presets: light, dark, red (brand red #E51932, black, white).
- Refuse to save if the text is hard to read on the background, or the price on the
  card. Pick dark or white text on the card and accent automatically by luminance.
- Toggles: logo, picture, category, SKU, barcode number, stock note, VAT note,
  language buttons. Defaults: barcode and stock off, the rest on.
- Price size: normal or large. Result time: 5 to 120 seconds. Starting language.
  Custom idle headline per language (max 80 chars; empty = standard text).
- Live preview in 1280 x 800 proportions with idle / item / not found states and
  upright / lying orientation, using a made-up sample item.
- "Standard design" button restores the defaults. Screens pick up a saved design from
  the next scan.
- Sanitize everything read from storage: an invalid value falls back to its default.

7. TESTS
- Lookup by barcode, 1C barcode, SKU, article, serial number; non-sellable items are
  not found.
- Unknown, replaced and switched-off tokens; a switched-off device stops showing data
  on an open screen.
- Rate limit; image route refuses a wrong token; design validation and contrast check;
  permission on both settings pages.