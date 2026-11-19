<?php

// Eye care: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Comprehensive Ophthalmology', 'description' => 'Eye examinations and common eye conditions'],
        ['name' => 'Optometry and Refraction', 'description' => 'Vision testing and spectacle prescriptions'],
        ['name' => 'Cataract and Retina', 'description' => 'Cataract assessment and retinal care'],
    ],
    'services' => [
        ['name' => 'Eye consultation', 'category' => 'consultation', 'fee' => 400],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 200],
        ['name' => 'Refraction and spectacle prescription', 'category' => 'procedure', 'fee' => 300],
        ['name' => 'Intraocular pressure (IOP) check', 'category' => 'procedure', 'fee' => 200],
        ['name' => 'Dilated fundus examination', 'category' => 'procedure', 'fee' => 400],
        ['name' => 'Contact lens fitting', 'category' => 'procedure', 'fee' => 600],
        ['name' => 'Visual field test', 'category' => 'lab', 'fee' => 800],
        ['name' => 'OCT scan', 'category' => 'lab', 'fee' => 1500],
    ],
    'inventory_categories' => ['Eye drops and ointments', 'Contact lens trial sets', 'Spectacle frames and lenses', 'Diagnostic consumables', 'Disposables and PPE'],
    'expense_categories' => ['Equipment servicing and calibration', 'Optical lab charges'],
];
