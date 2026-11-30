<?php

// Pharmacy: see the dispensing queue; confirm dispensing (the only thing that takes stock for a prescription); bill dispensed medicines.
// Nobody but the admin and the pharmacist role has these by default: doctors prescribe, they do not dispense.
return [
    'permissions' => ['pharmacy.view', 'pharmacy.dispense', 'pharmacy.bill'],
    'roles' => [
        'pharmacist' => ['dashboard.view', 'pharmacy.view', 'pharmacy.dispense', 'pharmacy.bill', 'inventory.view', 'invoices.view', 'payments.collect'],
    ],
];
