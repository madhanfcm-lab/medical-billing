<?php

// Gynaecology: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Gynaecology', 'description' => 'Women’s health and menstrual problems'],
        ['name' => 'Antenatal Care', 'description' => 'Care during pregnancy'],
        ['name' => 'Family Planning', 'description' => 'Contraception and fertility advice'],
    ],
    'services' => [
        ['name' => 'Gynaecology consultation', 'category' => 'consultation', 'fee' => 500],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 250],
        ['name' => 'Antenatal visit', 'category' => 'consultation', 'fee' => 400],
        ['name' => 'Pap smear', 'category' => 'procedure', 'fee' => 800],
        ['name' => 'Contraceptive counselling and insertion', 'category' => 'procedure', 'fee' => 1000],
        ['name' => 'Pelvic ultrasound', 'category' => 'lab', 'fee' => 1000],
        ['name' => 'Obstetric ultrasound', 'category' => 'lab', 'fee' => 1200],
        ['name' => 'Urine pregnancy test', 'category' => 'lab', 'fee' => 100],
    ],
    'inventory_categories' => ['Medicines and supplements', 'Contraceptives', 'Screening consumables', 'Ultrasound consumables', 'Disposables and PPE'],
    'expense_categories' => ['Equipment servicing and calibration', 'Biomedical waste disposal'],
];
