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
];
