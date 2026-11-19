<?php

// Orthopaedics: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Joint Care', 'description' => 'Knee, hip and shoulder conditions'],
        ['name' => 'Spine Care', 'description' => 'Back and neck conditions'],
        ['name' => 'Fracture and Trauma Care', 'description' => 'Injuries and fractures'],
    ],
    'services' => [
        ['name' => 'Orthopaedic consultation', 'category' => 'consultation', 'fee' => 500],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 250],
        ['name' => 'Plaster cast application', 'category' => 'procedure', 'fee' => 1200],
        ['name' => 'Splint or brace fitting', 'category' => 'procedure', 'fee' => 800],
        ['name' => 'Joint injection', 'category' => 'procedure', 'fee' => 1500],
        ['name' => 'Dressing and suture removal', 'category' => 'procedure', 'fee' => 250],
        ['name' => 'X-ray (per view)', 'category' => 'lab', 'fee' => 300],
    ],
    'inventory_categories' => ['Plaster and cast materials', 'Splints, braces and supports', 'Injectables', 'Dressings and sutures', 'Disposables and PPE'],
    'expense_categories' => ['Equipment servicing and calibration', 'Biomedical waste disposal'],
];
