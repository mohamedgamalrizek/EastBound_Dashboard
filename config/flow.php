<?php

return [
    'roles' => ['ceo' => 'CEO (view only)', 'b2bmanager' => 'Sales Manager B2B', 'rep' => 'Sales Rep', 'manager' => 'Sales Manager', 'accounting' => 'Accounting', 'reservation' => 'Reservation', 'gm' => 'General Manager', 'b2bsales' => 'Sales B2B', 'b2b' => 'B2B Partner'],
    'permissions' => [
        'ceo' => ['seeCost', 'seePlan', 'seeAcc'],
        'b2bmanager' => ['b2b'],
        'rep' => ['editProgram', 'clientAccept', 'editPlan', 'upload', 'seePlan'],
        'manager' => ['approve', 'seePlan', 'assign'],
        'accounting' => ['seeCost', 'confirmPay', 'payVendor', 'close', 'seePlan', 'seeAcc', 'editExp', 'editVendors'],
        'reservation' => ['seeCost', 'book', 'editHotels', 'editVendors'],
        'gm' => ['editProgram', 'clientAccept', 'editPlan', 'upload', 'seePlan', 'approve', 'assign', 'seeCost', 'confirmPay', 'payVendor', 'close', 'seeAcc', 'editExp', 'editVendors', 'book', 'editHotels', 'b2b', 'manageUsers', 'editSources', 'manageSettings'],
        'b2bsales' => ['b2b'],
        'b2b' => [],
    ],
];
