# RSG:pos on Laravel — project materials

| File | What it is |
| --- | --- |
| `RSG-pos-Laravel-prompt.md` | Full project prompt for Claude Code / a developer (same text as the doc) |
| `RSG-pos-Laravel-prompt.docx` | The same prompt as Word |
| `media/architecture.png` | Architecture diagram: browser → Laravel → DALION OData |
| `designs/` | Screen designs, source files of the design canvas |

## Designs

Open them in the browser here: https://claude.ai/artifact/SP93Wce8DKxGhmkVm1TMkq

The `.dc.html` files in `designs/` are the canvas source (they need the canvas runtime, so they will not open alone in a browser). Use them as a reference for markup, colours and sizes:

| File | Screen |
| --- | --- |
| `Login.dc.html` | Login (no top bar, base + Изменить, RU/UZ) |
| `Main.dc.html` | Till: catalogue + receipt, amber unsent-sales strip |
| `Payment.dc.html` | Payment dialog (F9) |
| `Customer.dc.html` | Customer search + new customer in Retail |
| `Held.dc.html` | Held receipts (empty till) |
| `Sales.dc.html` | Sales with DALION statuses |
| `Settings.dc.html` | Settings cards |
| `BaseChange.dc.html` | Change base dialog |
| `Admin.dc.html` | Admin: tills and browser binding |
| `canvas.json` | Canvas layout |

Project doc (editable): https://claude.ai/artifact/69xsLbdJzrD8ojPse5LyfU
