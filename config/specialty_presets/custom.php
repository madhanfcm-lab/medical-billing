<?php

// Custom: a neutral starting point for a clinic whose specialty is not in the list. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Consultation', 'description' => 'Consultations and follow-ups'],
        ['name' => 'Procedures', 'description' => 'Treatments and procedures'],
    ],
    'services' => [
        ['name' => 'Consultation', 'category' => 'consultation', 'fee' => 400],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 200],
        ['name' => 'Procedure (minor)', 'category' => 'procedure', 'fee' => 1000],
        ['name' => 'Laboratory or diagnostic test', 'category' => 'lab', 'fee' => 500],
    ],
    'inventory_categories' => ['Medicines and consumables', 'Disposables and PPE', 'Equipment accessories'],
    'expense_categories' => ['Equipment servicing and calibration'],
    'website' => [
        'schema_type' => 'MedicalClinic',
        'terms' => [],
        'tagline' => 'Care that starts with listening.',
        'intro' => 'Honest, caring healthcare. Book an appointment online or call us, and we will arrange a time that suits you.',
        'treatments' => [
            [
                'title' => 'Consultation', 'category' => 'Consultation', 'icon' => 'bi-heart-pulse', 'tag' => 'Start here',
                'text' => 'Time to explain what is troubling you, an examination and a clear plan.',
                'body' => "A consultation covers your history, an examination and, where needed, tests. We explain what we find, the options and the cost before any treatment begins.\n\nAdd your own treatments under Website, Treatments so that this page describes what your clinic actually offers.",
                'benefits' => ['An unhurried examination', 'Advice in plain language', 'A clear plan and follow-up'],
                'faqs' => [['q' => 'What should I bring?', 'a' => 'Any previous reports and prescriptions, and a list of the medicines you take.']],
            ],
        ],
    ],
];
