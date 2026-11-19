<?php

// Physiotherapy: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Musculoskeletal Physiotherapy', 'description' => 'Back, neck, joint and muscle problems'],
        ['name' => 'Neurological Rehabilitation', 'description' => 'Stroke and nerve-related rehabilitation'],
        ['name' => 'Sports and Post-operative Rehabilitation', 'description' => 'Return to activity after injury or surgery'],
    ],
    'services' => [
        ['name' => 'Physiotherapy assessment', 'category' => 'consultation', 'fee' => 500],
        ['name' => 'Follow-up assessment', 'category' => 'consultation', 'fee' => 300],
        ['name' => 'Physiotherapy session', 'category' => 'procedure', 'fee' => 600],
        ['name' => 'Electrotherapy session (TENS / ultrasound)', 'category' => 'procedure', 'fee' => 300],
        ['name' => 'Manual therapy session', 'category' => 'procedure', 'fee' => 800],
        ['name' => 'Exercise therapy session', 'category' => 'procedure', 'fee' => 500],
        ['name' => 'Home visit session', 'category' => 'procedure', 'fee' => 1000],
        ['name' => 'Session package (10 sessions)', 'category' => 'other', 'fee' => 5000],
    ],
    'inventory_categories' => ['Taping and bandages', 'Electrode pads and gels', 'Exercise bands and balls', 'Hot and cold packs', 'Disposables and linen'],
    'expense_categories' => ['Equipment servicing and calibration', 'Linen and laundry'],
];
