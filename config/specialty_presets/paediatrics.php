<?php

// Paediatrics: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'General Paediatrics', 'description' => 'Illness and growth in infants, children and teenagers'],
        ['name' => 'Immunisation', 'description' => 'Vaccination and well-baby visits'],
        ['name' => 'Child Development', 'description' => 'Growth, learning and behaviour'],
    ],
    'services' => [
        ['name' => 'Paediatric consultation', 'category' => 'consultation', 'fee' => 400],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 200],
        ['name' => 'Newborn and well-baby check', 'category' => 'consultation', 'fee' => 500],
        ['name' => 'Vaccine administration charge', 'category' => 'procedure', 'fee' => 100],
        ['name' => 'Nebulisation', 'category' => 'procedure', 'fee' => 150],
        ['name' => 'Growth and development assessment', 'category' => 'procedure', 'fee' => 800],
        ['name' => 'Blood sugar test', 'category' => 'lab', 'fee' => 80],
    ],
    'inventory_categories' => ['Vaccines (cold chain)', 'Medicines and syrups', 'Dressings and consumables', 'Disposables and PPE', 'Growth monitoring supplies'],
    'expense_categories' => ['Cold chain maintenance', 'Biomedical waste disposal'],
];
