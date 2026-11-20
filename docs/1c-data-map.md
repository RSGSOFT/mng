# 1C data map

What this app takes from 1C, what it sends to 1C, and where each piece lands in the app.

- Checked on 2026-11-20 against the demo base `http://192.168.1.219:8080/demo/odata/standard.odata`, with read-only requests. Every 1C object and field name below was seen in a real response; none is guessed.
- "In this app" names the table the copied CRM uses today. Some will be renamed or reshaped when the 1C connection is built.
- The **Status** column is the part for the owner to decide:
  - **Decided**: a recorded decision needs this data.
  - **Proposed**: not decided yet; a suggestion.
  - **Later**: wanted, but not in the first version.
  - **Not planned**: exists in 1C; the app does not use it unless you say so.

The rules for all of it: the app only **reads** and **creates** in 1C. It never changes or deletes anything there.

## 1. Summary

### Read from 1C

| # | What | 1C object | Rows in demo | Used for | In this app | How often | Status |
|---|---|---|---|---|---|---|---|
| 1 | Items and their folders | `Catalog_Номенклатура` | 3,011 | Till, orders, price tags, price checker | `items` (folders → `categories`) | On a schedule | Decided |
| 2 | Units of items | `Catalog_ЕдиницыИзмерения` | not counted | Unit name and coefficient on a sale | `units` | On a schedule | Decided |
| 3 | Barcodes | `InformationRegister_Штрихкоды` | 2,826 | Scanning at the till and the price checker | `item_barcodes` | On a schedule | Decided |
| 4 | Sell prices | `InformationRegister_ЦеныНоменклатуры` | not counted | The one company sell price | price on `items` | On a schedule, often | Decided |
| 5 | Purchase prices | same register, the category the admin chooses as purchase price | not counted | Cost, visible only to admin and director | cost on `items` | On a schedule | Decided |
| 6 | Stock | `AccumulationRegister_ОстаткиНоменклатуры` | not counted | Shown at the till and on orders | not stored | Live, when shown | Decided |
| 7 | Customers | `Catalog_Контрагенты` | 886 | Orders, agreements, trusted companies | `partners` | On a schedule | Decided |
| 8 | All customer contracts | `Catalog_ДоговорыКонтрагентов` | not counted | Shown on the customer card; "has a contract" → post the Счёт | to be added | On a schedule | Decided |
| 10 | Warehouses | `Catalog_Склады` | 4 | Admin chooses the main warehouse | `warehouses` | Daily | Decided |
| 11 | Firms | `Catalog_Фирмы` | 2 | Admin chooses the firm | a setting | Daily | Decided |
| 12 | Price categories | `Catalog_КатегорииЦен` | 4 | Admin chooses the sell price | a setting | Daily | Decided |
| 13 | Currencies | `Catalog_Валюты` | 5 | Currency of the Счёт | a setting | Daily | Decided |
| 14 | Goods arrivals | `Document_ПриходнаяНакладная` | not counted | Task to enter serial numbers | `goods_receipts` | On a schedule | Decided |
| 15 | The Счёт, read back | `Document_Счет` | not counted | 1C number and "posted" on our order | `orders` | After sending, then daily | Decided |
| 17 | Shipment documents | `Document_РасходнаяНакладная` | not counted | Tick "written off in 1C" automatically | to be added | On a schedule | Later |
| 18 | Tax classifier codes | `Catalog_Тасниф`, `Catalog_ТаснифУБ` | not counted | Fiscal receipts (HIPPO) | to be added | Daily | Later |
| 19 | Reserves in 1C | `AccumulationRegister_РезервыНоменклатуры` | not counted | Only to check if a posted Счёт reserves stock | none | One-time check | To check |

### Created in 1C

| # | What | 1C object | When | Status |
|---|---|---|---|---|
| A | The Счёт of an order | `Document_Счет` (then `Post()` if the customer has a contract) | Retail: at hand-over. B2B: when the whole flow is finished | Decided |
| B | A new customer | `Catalog_Контрагенты` | When created at the till or in the back office | Decided |
| C | Payment documents | `Document_ПриходныйКассовыйОрдер` (cash), `Document_ПлатежноеПоручение` (bank) | After a payment is recorded in the app | Later |

### In 1C but not planned

| What | 1C object | Why not |
|---|---|---|
| Customer bank accounts | `Catalog_БанковскиеСчета`, `Catalog_Банки` | The owner says 1C has no bank data for customers; bank details are typed in this app |
| 1C user list | `Catalog_Пользователи` (4 users in the demo base), `Catalog_Сотрудники` | A person is added to this app at their first sign-in; the list is not loaded. It contains no passwords (checked) |
| Item pictures | `Catalog_ХранилищеДополнительнойИнформации`, item field `ОсновноеИзображение_Key` | Pictures are uploaded in this app |
| Item characteristics | `Catalog_ХарактеристикиНоменклатуры` | Not in version 1; empty in the demo base |
| Promotion prices | `InformationRegister_ЦеныНоменклатурыПоАкции` | No old-price element on tags for now |
| Supplier prices | `InformationRegister_ЦеныНоменклатурыПоставщиков` | Purchasing in the app is not linked to 1C |
| Retail receipts, shift reports | `Document_Чек`, `Document_ОтчетКассовойСмены` | Sales go to 1C as Счёт |
| Returns | `Document_ВозвратТоваровОтПокупателя`, `Document_ВозвратТоваровПоставщику` | Returns are done in 1C only |
| Item categories list | `Catalog_КатегорииТоваров` | Item folders are used as categories |

## 2. Details: what is read

Only the fields the app would take are listed. Each object has many more.

### 2.1 Items — `Catalog_Номенклатура`

Folders and items are in the same list (`IsFolder`). Skip rows with `DeletionMark` or `Архивная`.

| 1C field | Meaning | In this app |
|---|---|---|
| `Ref_Key` | 1C identifier | `items.external_id` |
| `Code` | 1C code | `items.external_code` |
| `Description` | Name | item name |
| `НаименованиеПолное` | Long name | long name (price tags) |
| `Артикул` | Article | SKU |
| `IsFolder`, `Parent_Key` | Folder and its parent | category tree |
| `БазоваяЕдиницаИзмерения_Key` | Base unit | unit |
| `РазрешеноДробноеКоличество` | Fractional quantity allowed | quantity step 1 or 0.001 |
| `Услуга` | Is a service | service flag |
| `СтавкаНДС` | VAT rate | tax rate of the item |
| `ТаснифКод_Key` | Tax classifier code | Later, for fiscal receipts |
| `DeletionMark`, `Архивная` | Deleted or archived | item hidden, not deleted here |

Kept only in this app and never overwritten by a load: the web link for the QR code, "needs a serial number", the shelf place, the picture.

### 2.2 Units — `Catalog_ЕдиницыИзмерения`

A unit belongs to one item (`Owner`).

| 1C field | Meaning |
|---|---|
| `Ref_Key` | Identifier |
| `Owner` | The item it belongs to |
| `Description` | Unit name (шт, кг, коробка) |
| `Коэффициент` | How many base units it holds |

### 2.3 Barcodes — `InformationRegister_Штрихкоды`

Skip rows with `НеИспользуется`.

| 1C field | Meaning |
|---|---|
| `Штрихкод` | The barcode |
| `Номенклатура_Key` | The item |
| `ЕдиницаИзмерения_Key` | The unit this barcode sells |
| `ХарактеристикаНоменклатуры_Key` | Characteristic (ignored in version 1) |
| `НеИспользуется` | Not in use |

### 2.4 Prices — `InformationRegister_ЦеныНоменклатуры`

Read as the latest price of one price category:
`InformationRegister_ЦеныНоменклатуры_RecordType/SliceLast(Condition='КатегорияЦен_Key eq guid'<KEY>'')`. This form works on the demo base.

| 1C field | Meaning |
|---|---|
| `Номенклатура_Key` | The item |
| `КатегорияЦен_Key` | The price category |
| `Цена` | The price |
| `Period` | Date the price was set (gives "price changed" for price tags) |

Price categories in the demo base: Закупочная, Розничная, Закупочная USD, Розничная USD.

### 2.5 Stock — `AccumulationRegister_ОстаткиНоменклатуры/Balance()`

Not stored. Asked when a screen needs it, and kept in memory for under a minute.

| 1C field | Meaning |
|---|---|
| `Номенклатура_Key` | The item |
| `Склад_Key` | The warehouse |
| `Фирма_Key` | The firm |
| `КоличествоBalance` | Quantity in stock |

Shown to the user as: 1C stock − goods on open orders − goods handed over but not yet written off in 1C.

### 2.6 Customers — `Catalog_Контрагенты`

Folders and customers are in the same list. Skip `DeletionMark`.

| 1C field | Meaning | In this app |
|---|---|---|
| `Ref_Key` | Identifier | `partners.external_id` |
| `Code` | 1C code | `partners.external_code` |
| `Description` | Name | name |
| `НаименованиеПолное` | Full legal name | legal name |
| `ИНН` | Tax number | tax id |
| `КонтактныеТелефоны` | Phones | phone |
| `АдресЭлектроннойПочты` | Email | email |
| `ЮридическийАдрес`, `ПочтовыйАдрес` | Legal and postal address | address (agreements) |
| `ВидКонтрагента` | Company or private person | customer type |
| `ПлательщикНДС` | VAT payer | VAT flag |
| `ОсновнойДоговорКонтрагента_Key` | Main contract (empty = none) | decides whether the Счёт is posted |
| `ОсновнойСчетКонтрагента_Key` | Main bank account | bank details (see 2.8) |
| `Parent_Key` | Folder, for example "Retail" | folder |

Kept only in this app: trusted mark, days to pay, maximum debt, contact people, notes.

### 2.7 Contracts — `Catalog_ДоговорыКонтрагентов`

| 1C field | Meaning |
|---|---|
| `Ref_Key`, `Owner_Key` | Identifier and the customer |
| `Номер`, `Дата`, `Description` | Number, date, name |
| `ДатаНачалаДействияДоговора`, `ДатаОкончанияДействияДоговора` | Valid from and to |
| `ЧислоДнейЗадолженности` | Days of allowed debt |
| `Статус`, `ВидДоговора` | Status and kind |

### 2.8 Bank accounts — `Catalog_БанковскиеСчета`, `Catalog_Банки` (not loaded; kept for reference)

| 1C field | Meaning |
|---|---|
| `Owner` | The customer (or firm) the account belongs to |
| `НомерСчета` | Account number |
| `Банк_Key` | The bank (name and МФО are in `Catalog_Банки`; its fields are not read yet) |
| `Валюта_Key` | Currency |

### 2.9 Setting lists

`Catalog_Склады`, `Catalog_Фирмы`, `Catalog_КатегорииЦен`, `Catalog_Валюты`: `Ref_Key`, `Description`, `DeletionMark` (and `Code` for currencies). The admin picks one of each in settings.

Demo base values: warehouses ICETEC, Списание, Основные средства, Торговый зал; firms ICETEC, Основная фирма; currencies RUB, GOLD 999, SUM (code 860), USD, EUR.

### 2.10 Goods arrivals — `Document_ПриходнаяНакладная`

| 1C field | Meaning |
|---|---|
| `Ref_Key`, `Number`, `Date`, `Posted` | Identifier, number, date, posted |
| `Контрагент_Key` | Supplier |
| `Склад_Key`, `Фирма_Key` | Warehouse and firm |
| `Товары` → `Номенклатура_Key`, `Количество`, `ЕдиницаИзмерения_Key`, `Коэффициент` | What arrived and how many |
| `Товары` → `Цена`, `Сумма` | Purchase price: shown only to admin and director |

### 2.11 1C users — `Catalog_Пользователи` (not loaded; kept for reference)

`Catalog_Пользователи`: `Ref_Key`, `Description`, `Сотрудник_Key`, `DeletionMark`. There is no password field in it or in any other published object (checked). Sign-in does not use this list: the app checks the login and password by making a request to 1C with them. `Catalog_Сотрудники` returned no rows in the demo base.

## 3. Details: what is created

### 3.1 Счёт — `Document_Счет`

| 1C field | Value the app writes |
|---|---|
| `Ref_Key` | Made by the app (the order's identifier), so sending twice never makes two documents |
| `Date` | The order's creation date |
| `Фирма_Key`, `Склад_Key`, `КатегорияЦен_Key`, `ВалютаДокумента_Key` | The company-wide settings chosen by the admin |
| `Контрагент_Key` | The customer |
| `ДоговорКонтрагента_Key` | The customer's main contract, if any |
| `ВидОперации` | Счет |
| `КурсВзаиморасчетов`, `КратностьВзаиморасчетов` | 1, 1 |
| `УчитыватьНДС`, `СуммаВключаетНДС` | Open: VAT question for the accountant |
| `СуммаДокумента` | Order total |
| `Комментарий` | Order number, payment method, employee name |
| `Товары` | `LineNumber`, `Номенклатура_Key`, `ЕдиницаИзмерения_Key`, `Коэффициент`, `Количество`, `Цена`, `Сумма`, `ПроцентСкидки`, `СуммаСкидки`, `СтавкаНДС`, `СуммаНДС` |

Read back after sending: `Number`, `Posted`.

The owner also wants these filled (decided 2026-11-20): `АдресДоставки`, `Телефон` and `КонтактноеЛицо` from the order; `Курьер_Key` when the order is delivered (this needs the couriers in 1C matched to people in this app, and the courier list has not been read yet); `СтатусОплачен` as the app knows it at the moment of sending. The values these fields accept must be read from real documents before writing them.

Not filled: `Статус`, `СтатусРезерв`, `ДатаОплаты`.

### 3.2 New customer — `Catalog_Контрагенты`

`Description`, `НаименованиеПолное`, `Parent_Key` (the "Retail" folder for private persons), `ВидКонтрагента`, `КонтактныеТелефоны`, and when given `ИНН`, `ПочтовыйАдрес`.

### 3.3 Payment documents (later)

- Cash: `Document_ПриходныйКассовыйОрдер` — `Date`, `Контрагент_Key`, `Фирма_Key`, `ВалютаДокумента_Key`, `СуммаДокумента`, `Касса_Key`, `ДокументОснование`, `Комментарий`.
- Bank: `Document_ПлатежноеПоручение` — `Date`, `Контрагент_Key`, `Фирма_Key`, `БанковскийСчет_Key`, `СуммаДокумента`, `НазначениеПлатежа`, `ВходящийНомер`, `ВходящаяДата`, `ДокументОснование`.

Which of these fields 1C requires has not been tested; nothing has been created in 1C yet.

## 4. For the owner to decide

All eight questions were answered by the owner on 2026-11-20:

1. **Sell price:** the price categories are loaded into admin settings and the admin chooses which one is the sell price.
2. **Main warehouse and firm:** the same; loaded into admin settings and chosen there.
3. **Purchase prices:** loaded; the admin chooses which price category is the purchase price; visible only to admin and director.
4. **Contracts:** load all contracts of all customers.
5. **Bank accounts:** not from 1C (it has no such data for customers); typed in this app.
6. **1C users:** not loaded; a person is added at their first sign-in and then gets roles from the admin.
7. **Extra Счёт fields:** fill delivery address, phone and contact person, the courier, and the paid status.
8. **The real base:** the same 1C program as the demo base, with OData already switched on.

## 5. To check on the 1C side

- Does a posted Счёт reserve stock in 1C (`СтатусРезерв`, `AccumulationRegister_РезервыНоменклатуры`)? If yes, the app's "available stock" sum must not subtract the same goods twice.
- VAT on the Счёт: the old till design writes it with no VAT, while items carry `СтавкаНДС` and prices include 12%.
- Is `ТаснифКод_Key` the code that fiscal receipts need?
