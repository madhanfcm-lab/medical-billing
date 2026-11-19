<?php

// General Medicine: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'General Medicine', 'description' => 'Consultations for adults'],
        ['name' => 'Family Medicine', 'description' => 'Care for the whole family'],
        ['name' => 'Diabetes and Lifestyle', 'description' => 'Diabetes, blood pressure and weight care'],
    ],
    'services' => [
        ['name' => 'General consultation', 'category' => 'consultation', 'fee' => 300],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 150],
        ['name' => 'ECG', 'category' => 'procedure', 'fee' => 300],
        ['name' => 'Nebulisation', 'category' => 'procedure', 'fee' => 150],
        ['name' => 'Dressing and minor wound care', 'category' => 'procedure', 'fee' => 200],
        ['name' => 'Injection and drip administration', 'category' => 'procedure', 'fee' => 150],
        ['name' => 'Blood sugar test', 'category' => 'lab', 'fee' => 80],
        ['name' => 'Health check-up package', 'category' => 'other', 'fee' => 1500],
    ],
    'inventory_categories' => ['Medicines and injectables', 'Dressings and consumables', 'Disposables and PPE', 'Diagnostic strips and reagents', 'IV fluids'],
    'expense_categories' => ['Biomedical waste disposal', 'Laboratory send-out charges'],
];
