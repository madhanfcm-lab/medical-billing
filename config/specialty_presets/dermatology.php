<?php

// Dermatology: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Medical Dermatology', 'description' => 'Skin, hair and nail conditions'],
        ['name' => 'Cosmetic Dermatology', 'description' => 'Skin and hair procedures'],
        ['name' => 'Dermatosurgery', 'description' => 'Minor skin procedures'],
    ],
    'services' => [
        ['name' => 'Dermatology consultation', 'category' => 'consultation', 'fee' => 500],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 250],
        ['name' => 'Skin biopsy', 'category' => 'procedure', 'fee' => 2500],
        ['name' => 'Wart or mole removal (per lesion)', 'category' => 'procedure', 'fee' => 1500],
        ['name' => 'Chemical peel', 'category' => 'procedure', 'fee' => 2500],
        ['name' => 'Laser hair reduction (per session)', 'category' => 'procedure', 'fee' => 3000],
        ['name' => 'Acne scar treatment session', 'category' => 'procedure', 'fee' => 4000],
        ['name' => 'Skin allergy patch test', 'category' => 'lab', 'fee' => 3000],
    ],
    'inventory_categories' => ['Topical medicines and creams', 'Peel and procedure solutions', 'Anaesthetics', 'Sutures and dressings', 'Disposables and PPE'],
    'expense_categories' => ['Equipment servicing and calibration', 'Biomedical waste disposal'],
];
