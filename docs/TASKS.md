# Task list

Started 2026-11-20. The decisions behind every task are in `CLAUDE.md`; this file only tracks what is done and what is next. Tick a task when it is built, tested and confirmed by the owner.

## Done

- [x] Copy the CRM into this project (all tests pass)
- [x] Record the owner's decisions in `CLAUDE.md`
- [x] Agreement constructor: blocks, variants, hand edits, goods table from Excel
- [x] Admin panel mock (https://claude.ai/artifact/GwQzyyZgMhzCimpBUa9MQD)
- [x] Git history on this computer

## Ready to build now (no 1C needed)

- [ ] 1. Price checker: remove stock, add the item web link, show its QR code. Built and tested 2026-12-21; waiting for the owner to confirm it
- [ ] 2. Roles: several roles per person, the new role list (with project manager); departments kept only as a label, one per employee, giving no rights; a default role for new people (menu visible but disabled, no dashboard, only the instructions page works). Built and tested 2026-12-21; waiting for the owner to confirm it
- [ ] 3. Hide leads and offers from the menu
- [ ] 4. Remove outside sharing: customer portal, bid links, shared offer links
- [ ] 5. Remove the Telegram customer chat and the AI assistant; keep staff notifications
- [ ] 6. Remove English; keep Uzbek and Russian
- [ ] 7. Remove write-offs, stock corrections and the stock comparison; keep shelf places
- [ ] 8. Hide purchase prices from everyone except admin and director
- [ ] 9. Tasks: one "my work" list for each employee
- [ ] 9a. Projects: customer and internal projects per department, one owner per project, task board with columns, a finished project lives on as a "product", project tasks shown in "my work"
- [ ] 10. Order PDF download (needs the owner's yes for one extra library)
- [ ] 11. Label designer: long name, 1C code, QR link, operator may edit templates
- [ ] 12. Order flow: three tracks, hand-over rule, trusted companies, part payments, discount alert
- [ ] 13. "Goods left, not yet written off in 1C" list for the director
- [ ] 14. Driver's phone screen for deliveries and payment on delivery

## Needs the 1C connection first

- [ ] 15. 1C connection and its settings screen
- [ ] 16. Sign-in with the 1C login and password
- [ ] 17. Loading from 1C on a schedule: items, units, barcodes, prices, customers
- [ ] 18. Stock read live from 1C
- [ ] 19. Sending the Счёт to 1C through the queue
- [ ] 20. Reading arrival documents from 1C, with a task to enter serials
- [ ] 21. Remove the CRM's old 1C exchange (where 1C calls the app)
- [ ] 22. The till at `/pos`

## Later, as decided

- [ ] 23. Sending payments to 1C
- [ ] 24a. Hikvision: Settings → Attendance terminal (address, device login, password, connection test). Built and tested 2026-11-25; waiting for the owner to confirm it on the real device
- [ ] 24. Hikvision: store events, then the sign-in check and Telegram message
- [ ] 25. Fiscal receipts through HIPPO
- [ ] 26. Matching Excel rows to our items in agreements

## Waiting on the owner

- [ ] One real Excel file from the accounting software (to check the column guessing)
- [ ] Should hand-edited agreements need a second person's approval? (on until decided)
- [ ] Hikvision: type the device password into Settings → Attendance terminal and press "Test connection" (one device, model DS-K1T343EWX, at 192.168.1.135)
- [ ] Hikvision: turn on automatic time sync (NTP) on the terminal; its clock is set by hand
- [ ] HIPPO documentation or a contact for its connection
- [ ] Confirm the application opens in the browser and sign-in works

## To check with the accountant

- [ ] VAT on the Счёт sent to 1C (the old till design sends it with no VAT; prices include 12%)
- [ ] A B2B Счёт arriving back-dated in a month that is already closed
- [ ] The fiscal receipt date differing from the Счёт date
