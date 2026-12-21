<?php

/*
|--------------------------------------------------------------------------
| Central permission map
|--------------------------------------------------------------------------
|
| ability => [role => scope]. Policies ask App\Authorization\PermissionMap, which returns the widest
| scope granted by any role the user holds: a person with several roles has the rights of all of them.
| Roles are the only source of rights (rsg-mng, 2026-11-20): departments give none.
|
| Roles: App\Enums\UserRole. Scopes (narrow to wide): own < linked < all.
|
| The admin is for IT settings (owner, 2026-12-21): opens and sees everything and manages settings, but
| approves or changes business records only when they also hold a business role such as director. So
| `admin` is listed on the "view" and settings abilities and nowhere else; there is no central bypass.
|
| Cashier, delivery and project manager only see the catalogue until their own screens are built.
|
| Portal users never match any grant. Abilities missing here are denied. Users and settings pages
| keep their own admin-only policies.
|
*/

return [

    'abilities' => [

        // Organization
        'departments.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all'],
        'departments.manage' => ['admin' => 'all'],
        'users.telegram.force_link' => ['admin' => 'all'],
        'settings.manage' => ['admin' => 'all'],

        // Customers and partners. Managers and operators open every customer.
        'customers.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all', 'warehouse_operator' => 'all', 'import_manager' => 'all', 'export_manager' => 'all', 'service_engineer' => 'all'],
        'partners.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'import_manager' => 'all', 'export_manager' => 'all'],
        'customers.create' => ['manager' => 'all', 'operator' => 'all'],
        'customers.update' => ['manager' => 'all', 'operator' => 'all'],
        'customers.change_owner' => ['director' => 'all', 'manager' => 'all'],
        'customers.commercial_terms' => ['director' => 'all', 'manager' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'customers.archive' => ['director' => 'all', 'manager' => 'all'],
        'customers.restore' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all'],
        'customers.resync' => ['admin' => 'all', 'manager' => 'all', 'operator' => 'all'],
        'customers.portal_access' => ['manager' => 'all', 'operator' => 'all'],
        'customers.finance_details' => ['manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all'],

        // Catalogue: 1C owns the items; only fields that belong to this app are editable.
        'catalog.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'cashier' => 'all', 'accountant' => 'all', 'financist' => 'all', 'warehouse_operator' => 'all', 'delivery' => 'all', 'import_manager' => 'all', 'export_manager' => 'all', 'service_engineer' => 'all', 'project_manager' => 'all'],
        'catalog.edit_local' => ['admin' => 'all', 'manager' => 'all'],
        'catalog.edit_accounting_codes' => ['admin' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'catalog.edit_serial_tracking' => ['admin' => 'all', 'financist' => 'all', 'warehouse_operator' => 'all'],
        'catalog.edit_warranty' => ['admin' => 'all', 'manager' => 'all', 'warehouse_operator' => 'all'],
        'catalog.edit_cargo' => ['admin' => 'all', 'manager' => 'all', 'import_manager' => 'all', 'export_manager' => 'all'],
        'catalog.manage_alternatives' => ['manager' => 'all', 'import_manager' => 'all'],
        'catalog.portal' => ['admin' => 'all', 'manager' => 'all'],

        // Showroom equipment. Printing price tags needs only catalog.view.
        'labels.design' => ['admin' => 'all', 'manager' => 'all'],
        'price_checkers.manage' => ['admin' => 'all', 'manager' => 'all'],

        // Leads and offers.
        'leads.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all'],
        'leads.create' => ['manager' => 'all', 'operator' => 'all'],
        'leads.update' => ['manager' => 'all', 'operator' => 'all'],
        'leads.assign' => ['director' => 'all', 'manager' => 'all'],
        'offers.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'financist' => 'all'],
        'offers.create' => ['manager' => 'all', 'operator' => 'all'],
        'offers.update' => ['manager' => 'all', 'operator' => 'all'],
        'offers.approve' => ['director' => 'all', 'manager' => 'all'],
        'offers.approve_below_cost' => ['director' => 'all', 'manager' => 'all'],
        'offers.withdraw' => ['director' => 'all', 'manager' => 'all'],

        // Orders. The operator does the routine work; cancelling and overriding are decisions.
        'orders.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all', 'warehouse_operator' => 'all', 'export_manager' => 'all'],
        'orders.confirm' => ['manager' => 'all', 'operator' => 'all'],
        'orders.create' => ['manager' => 'all', 'operator' => 'all'],
        'orders.pack' => ['warehouse_operator' => 'all'],
        'packaging.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'warehouse_operator' => 'all'],
        'orders.amend' => ['manager' => 'all', 'operator' => 'all'],
        'orders.cancel' => ['director' => 'all', 'manager' => 'all'],
        'orders.close' => ['manager' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'orders.override_hold' => ['director' => 'all', 'manager' => 'all', 'financist' => 'all'],
        'orders.waive_agreement' => ['director' => 'all', 'manager' => 'all', 'financist' => 'all'],
        'orders.poa_tick' => ['manager' => 'all', 'operator' => 'all', 'accountant' => 'all'],
        'orders.poa_untick' => ['manager' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'orders.poa_requirement' => ['director' => 'all', 'manager' => 'all', 'financist' => 'all'],
        'orders.poa_override' => ['director' => 'all', 'manager' => 'all', 'financist' => 'all'],
        'orders.amend_schedule' => ['manager' => 'all', 'accountant' => 'all', 'financist' => 'all'],

        // Agreements.
        'agreements.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'agreements.prepare' => ['manager' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'agreements.send' => ['manager' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'agreements.upload_scan' => ['manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'agreements.confirm_signed' => ['manager' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'agreements.approve' => ['director' => 'all', 'manager' => 'all', 'financist' => 'all'],
        'agreements.terminate' => ['director' => 'all', 'manager' => 'all', 'financist' => 'all'],
        'agreement_templates.manage' => ['admin' => 'all', 'manager' => 'all', 'financist' => 'all'],

        // Company profile, our bank accounts and signatories.
        'company.manage' => ['admin' => 'all', 'manager' => 'all', 'financist' => 'all'],

        // Customer requests.
        'requisitions.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all'],
        'requisitions.manage' => ['manager' => 'all', 'operator' => 'all'],

        // Service (Spec 09).
        'service.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'service_engineer' => 'all'],
        'service.manage' => ['manager' => 'all', 'service_engineer' => 'all'],
        'service.register' => ['manager' => 'all', 'operator' => 'all', 'service_engineer' => 'all'],

        // 1C exchange.
        'integration.docs' => ['admin' => 'all'],
        'onec.outbox.view' => ['admin' => 'all', 'accountant' => 'all', 'financist' => 'all'],

        // Order-to-cash (Spec 06 4.3): the accountant is the maker, the financist the checker. The operator
        // sends invoices. Approvals are never by the person who recorded the payment (checked in the actions).
        'accounting.credit' => ['financist' => 'all'],
        'invoices.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'invoices.issue' => ['manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'invoices.register_tax_doc' => ['accountant' => 'all', 'financist' => 'all'],
        'invoices.void_approve' => ['financist' => 'all'],
        'payments.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'payments.view_sensitive' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'payments.record' => ['accountant' => 'all', 'financist' => 'all'],
        'payments.allocate' => ['accountant' => 'all', 'financist' => 'all'],
        'payments.approve' => ['financist' => 'all'],
        'accounting.periods' => ['financist' => 'all'],
        'accounting.settings' => ['admin' => 'all', 'financist' => 'all'],
        'accounting.view_settings' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'receivables.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all'],

        // Stock documents and serial numbers.
        'stock.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'accountant' => 'all', 'financist' => 'all', 'warehouse_operator' => 'all', 'export_manager' => 'all'],
        'stock.receive' => ['warehouse_operator' => 'all'],
        'stock.deliver' => ['warehouse_operator' => 'all'],
        'stock.delivery_draft' => ['manager' => 'all', 'operator' => 'all', 'warehouse_operator' => 'all', 'export_manager' => 'all'],
        'stock.adjust_approve' => ['director' => 'all', 'manager' => 'all'],
        'serials.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all', 'warehouse_operator' => 'all', 'export_manager' => 'all'],
        'serials.view_customer' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all'],
        'serials.register' => ['warehouse_operator' => 'all'],
        'stock.reconciliation' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'accountant' => 'all', 'financist' => 'all', 'warehouse_operator' => 'all'],
        'stock_off.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'accountant' => 'all', 'financist' => 'all', 'warehouse_operator' => 'all', 'import_manager' => 'all'],
        'stock_off.view_value' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'accountant' => 'all', 'financist' => 'all', 'import_manager' => 'all'],
        'stock_off.create' => ['warehouse_operator' => 'all'],
        'stock_off.approve' => ['director' => 'all', 'manager' => 'all'],
        'stock_off.approve_high' => ['director' => 'all', 'financist' => 'all'],
        'stock_off.post' => ['warehouse_operator' => 'all'],
        'stock_off.claim' => ['warehouse_operator' => 'all', 'import_manager' => 'all'],
        'stock_adjust.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'accountant' => 'all', 'financist' => 'all', 'warehouse_operator' => 'all', 'import_manager' => 'all'],
        'stock_adjust.create' => ['warehouse_operator' => 'all'],

        // Suppliers and carriers.
        'counterparties.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'accountant' => 'all', 'financist' => 'all', 'import_manager' => 'all', 'export_manager' => 'all'],
        'counterparties.manage' => ['manager' => 'all', 'import_manager' => 'all', 'export_manager' => 'all'],
        'counterparties.qualify' => ['director' => 'all', 'manager' => 'all'],

        // Tenders and purchase orders (Spec 08). Bids stay sealed until opening for everyone except the
        // employee who entered them (TenderBidPolicy). Whoever prepares a tender never approves it.
        'tenders.purchase.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'financist' => 'all', 'import_manager' => 'all'],
        'tenders.transport.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'linked', 'financist' => 'all', 'import_manager' => 'all', 'export_manager' => 'all'],
        'tenders.purchase.create' => ['manager' => 'all', 'import_manager' => 'own'],
        'tenders.transport.create' => ['manager' => 'all', 'import_manager' => 'own', 'export_manager' => 'own'],
        'tenders.transport.request' => ['manager' => 'all', 'operator' => 'all', 'import_manager' => 'all', 'export_manager' => 'all'],
        'tenders.approve' => ['director' => 'all', 'manager' => 'all'],
        'tenders.ceo_approve' => ['director' => 'all'],
        'tenders.finance_approve' => ['financist' => 'all'],
        'tenders.fx.set' => ['manager' => 'all', 'financist' => 'all'],
        'tenders.view_bids' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'financist' => 'all', 'import_manager' => 'all', 'export_manager' => 'all'],
        'purchase_orders.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'accountant' => 'all', 'financist' => 'all', 'warehouse_operator' => 'all', 'import_manager' => 'all', 'export_manager' => 'all'],
        'purchase_orders.manage' => ['manager' => 'all', 'import_manager' => 'own'],

        // Telegram assistant knowledge.
        'assistant.manage' => ['admin' => 'all', 'manager' => 'all'],

        // Change log of a record: everyone who may see the record.
        'activity.view' => ['admin' => 'all', 'director' => 'all', 'manager' => 'all', 'operator' => 'all', 'accountant' => 'all', 'financist' => 'all', 'warehouse_operator' => 'all', 'import_manager' => 'all', 'export_manager' => 'all', 'service_engineer' => 'all'],

    ],

];
