<?php

return [
    'Dashboard & analytics' => [
        'dashboard' => ['Dashboard', ['view' => '*', 'view_pipeline' => ['gm', 'ceo'], 'view_financial' => ['gm', 'ceo']]],
        'notifications' => ['Notifications', ['view' => '*', 'mark_read' => '*']],
        'insights.profile' => ['My Profile analytics', ['view' => ['rep', 'b2bsales', 'manager', 'gm', 'ceo']]],
        'insights.requests' => ['All Requests', ['view' => ['gm', 'ceo']]],
        'insights.company' => ['Company Analytics', ['view' => ['gm', 'ceo'], 'create_source' => 'editSources']],
        'insights.sales' => ['Sales Team Analytics', ['view' => ['manager', 'gm', 'ceo']]],
        'flow' => ['Flow & Access Map', ['view' => ['rep', 'manager', 'accounting', 'reservation', 'gm', 'ceo', 'b2bmanager', 'b2bsales']]],
    ],
    'CRM & sales' => [
        'trips.leads' => ['Leads', ['view' => ['rep', 'manager', 'gm', 'ceo'], 'create' => ['rep', 'manager', 'gm'], 'delete' => ['manager', 'gm']]],
        'trips.trash' => ['Deleted Leads', ['view' => ['manager', 'gm'], 'restore' => ['manager', 'gm'], 'delete_permanently' => ['gm']]],
        'trips.assign' => ['Assign Leads', ['view' => ['manager', 'gm', 'ceo'], 'assign' => 'assign']],
        'trips.lost' => ['Lost Leads', ['view' => ['manager', 'gm', 'ceo'], 'mark_lost' => 'editProgram', 'reopen' => 'assign']],
        'trips.customers' => ['Customers', ['view' => ['rep', 'manager', 'accounting', 'gm', 'ceo']]],
        'trips.file' => ['Trip file', [
            'view' => ['rep', 'manager', 'accounting', 'reservation', 'gm', 'ceo'],
            'update' => 'editProgram', 'edit_travelers' => 'editProgram', 'upload_passport' => 'editProgram',
            'download_passport' => ['rep', 'manager', 'accounting', 'reservation', 'gm', 'ceo'],
            'verify_traveler' => ['reservation&@seeCost', 'gm&@seeCost'], 'create_followup' => 'editProgram',
            'view_costs' => 'seeCost', 'view_accounting' => 'seeAcc',
        ]],
        'trips.quotations' => ['Quotations', [
            'view' => ['rep', 'manager', 'gm', 'ceo'], 'update' => 'editProgram', 'create_template' => 'editProgram',
            'submit' => 'editProgram', 'export' => ['rep', 'manager', 'accounting', 'reservation', 'gm', 'ceo'], 'accept' => 'clientAccept',
        ]],
        'trips.approvals' => ['Pending Approval', ['view' => ['manager', 'gm', 'ceo'], 'approve' => 'approve', 'return' => 'approve']],
        'trips.orders' => ['Sales Orders', ['view' => ['rep', 'manager', 'accounting', 'reservation', 'gm', 'ceo'], 'close' => 'close']],
    ],
    'Operations & catalogue' => [
        'trips.reservations' => ['Reservations Queue', ['view' => ['reservation', 'gm', 'ceo'], 'book' => 'book']],
        'trips.confirmed' => ['Confirmed Trips', ['view' => ['rep', 'manager', 'accounting', 'reservation', 'gm', 'ceo'], 'export' => 'seePlan']],
        'hotels' => ['Hotels & prices', [
            'view' => ['rep', 'manager', 'reservation', 'accounting', 'gm', 'ceo'],
            'create' => 'editHotels', 'update' => 'editHotels', 'delete' => 'editHotels', 'create_category' => 'editHotels',
        ]],
    ],
    'B2B & partner portal' => [
        'b2b.overview' => ['B2B Overview', ['view' => ['b2bmanager', 'gm', 'ceo'], 'export' => ['b2bmanager', 'gm', 'ceo'], 'assign' => ['b2bmanager', 'gm']]],
        'b2b.bookings' => ['B2B Bookings', ['view' => ['@b2b', 'ceo'], 'approve' => 'b2b', 'reject' => 'b2b', 'view_costs' => ['@b2b', 'ceo', 'reservation', 'accounting'], 'export' => ['@b2b', 'ceo'], 'download_traveler' => ['gm', 'ceo', 'b2bsales', 'b2bmanager', 'reservation', 'accounting']]],
        'b2b.reservation' => ['B2B Reservation Check', ['view' => ['reservation', 'gm', 'ceo'], 'confirm' => 'book', 'reject' => 'book', 'export' => ['reservation', 'gm', 'ceo']]],
        'b2b.packages' => ['B2B Packages', ['view' => ['@b2b', 'ceo'], 'view_costs' => ['@b2b', 'ceo'], 'create' => 'b2b', 'update' => 'b2b']],
        'b2b.partners' => ['B2B Partners', ['view' => ['@b2b', 'ceo'], 'create' => 'b2b', 'update' => 'b2b', 'delete' => 'b2b']],
        'partner.packages' => ['Partner Portal · Packages', ['view' => ['b2b'], 'book' => ['b2b'], 'create_request' => ['b2b']]],
        'partner.bookings' => ['Partner Portal · My Bookings', ['view' => ['b2b'], 'export' => ['b2b'], 'download_traveler' => ['b2b'], 'download_receipt' => ['b2b']]],
    ],
    'Accounting' => [
        'b2b.collections' => ['B2B Collections', ['view' => 'seeAcc', 'collect' => 'confirmPay', 'export' => 'seeAcc', 'download_receipt' => 'seeAcc']],
        'trips.payments' => ['Customer Payments', [
            'view' => ['accounting', 'gm', 'ceo'], 'view_plan' => 'seePlan', 'update' => 'editPlan',
            'upload' => 'upload', 'confirm' => 'confirmPay', 'reject' => 'confirmPay', 'download_proof' => 'seePlan',
        ]],
        'accounting.invoices' => ['Customer Invoices', ['view' => 'seeAcc', 'export' => 'seeAcc']],
        'accounting.receivables' => ['Receivables', ['view' => 'seeAcc']],
        'accounting.vendors' => ['Vendors', ['view' => ['accounting', 'reservation', 'gm', 'ceo'], 'create' => 'editVendors', 'update' => 'editVendors', 'delete' => ['gm&@editVendors', 'accounting&@editVendors'], 'create_transaction' => 'payVendor', 'view_financial' => 'seeAcc']],
        'accounting.bills' => ['Vendor Bills', ['view' => 'seeAcc', 'pay' => 'payVendor', 'update' => 'payVendor']],
        'accounting.payables' => ['Payables', ['view' => 'seeAcc']],
        'accounting.expenses' => ['Company Expenses', ['view' => 'seeAcc', 'create' => 'editExp', 'delete' => 'editExp', 'download_receipt' => 'seeAcc']],
        'accounting.report' => ['Financial Report', ['view' => 'seeAcc', 'export' => 'seeAcc']],
    ],
    'Website & system settings' => [
        'website' => ['Website Studio', ['view' => ['@manageSettings', 'ceo'], 'create' => 'manageSettings', 'update' => 'manageSettings', 'publish' => 'manageSettings']],
        'system' => ['System Settings', ['view' => ['@manageSettings', 'ceo'], 'update' => 'manageSettings']],
        'system.mail' => ['Mail configuration', ['view' => ['@manageSettings', 'ceo'], 'update' => 'manageSettings', 'test' => 'manageSettings']],
        'system.integrations' => ['Lead API integration', ['view' => ['@manageSettings', 'ceo'], 'reveal' => 'manageSettings', 'rotate' => 'manageSettings', 'revoke' => 'manageSettings']],
    ],
    'Accounts & personal settings' => [
        'users' => ['Users', ['view' => 'manageUsers', 'create' => 'manageUsers', 'update' => 'manageUsers']],
        'roles' => ['Roles & Permissions', ['view' => 'manageUsers', 'create' => 'manageUsers', 'update' => 'manageUsers', 'delete' => 'manageUsers']],
        'account.profile' => ['Personal profile', ['view' => '*', 'update' => '*', 'delete' => '*']],
        'account.security' => ['Personal security', ['view' => '*', 'update' => '*']],
        'account.appearance' => ['Appearance', ['view' => '*', 'update' => '*']],
    ],
];
