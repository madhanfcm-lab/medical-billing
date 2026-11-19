<?php

// ENT (ear, nose and throat): starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return [
    'departments' => [
        ['name' => 'Otology', 'description' => 'Ear conditions and hearing'],
        ['name' => 'Rhinology', 'description' => 'Nose and sinus conditions'],
        ['name' => 'Laryngology', 'description' => 'Throat and voice conditions'],
    ],
    'services' => [
        ['name' => 'ENT consultation', 'category' => 'consultation', 'fee' => 400],
        ['name' => 'Follow-up consultation', 'category' => 'consultation', 'fee' => 200],
        ['name' => 'Nasal endoscopy', 'category' => 'procedure', 'fee' => 800],
        ['name' => 'Ear wax removal', 'category' => 'procedure', 'fee' => 400],
        ['name' => 'Ear microscopy and cleaning', 'category' => 'procedure', 'fee' => 600],
        ['name' => 'Throat and laryngeal endoscopy', 'category' => 'procedure', 'fee' => 1000],
        ['name' => 'Pure tone audiometry', 'category' => 'lab', 'fee' => 500],
        ['name' => 'Tympanometry', 'category' => 'lab', 'fee' => 400],
    ],
    'inventory_categories' => ['Ear and nasal drops and sprays', 'Endoscope consumables', 'Dressings and packing', 'Disposables and PPE', 'Audiology consumables'],
    'expense_categories' => ['Equipment servicing and calibration', 'Biomedical waste disposal'],
];
