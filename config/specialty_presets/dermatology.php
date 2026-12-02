<?php

// Dermatology: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return array (
  'departments' => 
  array (
    0 => 
    array (
      'name' => 'Medical Dermatology',
      'description' => 'Skin, hair and nail conditions',
    ),
    1 => 
    array (
      'name' => 'Cosmetic Dermatology',
      'description' => 'Skin and hair procedures',
    ),
    2 => 
    array (
      'name' => 'Dermatosurgery',
      'description' => 'Minor skin procedures',
    ),
    3 => 
    array (
      'name' => 'Cosmetology and Aesthetics',
      'description' => 'Peels, lasers and skin rejuvenation',
    ),
    4 => 
    array (
      'name' => 'Trichology',
      'description' => 'Hair and scalp care',
    ),
  ),
  'services' => 
  array (
    0 => 
    array (
      'name' => 'Dermatology consultation',
      'category' => 'consultation',
      'fee' => 500,
    ),
    1 => 
    array (
      'name' => 'Follow-up consultation',
      'category' => 'consultation',
      'fee' => 250,
    ),
    2 => 
    array (
      'name' => 'Skin biopsy',
      'category' => 'procedure',
      'fee' => 2500,
    ),
    3 => 
    array (
      'name' => 'Wart or mole removal (per lesion)',
      'category' => 'procedure',
      'fee' => 1500,
    ),
    4 => 
    array (
      'name' => 'Chemical peel',
      'category' => 'procedure',
      'fee' => 2500,
    ),
    5 => 
    array (
      'name' => 'Laser hair reduction (per session)',
      'category' => 'procedure',
      'fee' => 3000,
    ),
    6 => 
    array (
      'name' => 'Acne scar treatment session',
      'category' => 'procedure',
      'fee' => 4000,
    ),
    7 => 
    array (
      'name' => 'Skin allergy patch test',
      'category' => 'lab',
      'fee' => 3000,
    ),
    8 => 
    array (
      'name' => 'Wart and skin-tag cautery',
      'category' => 'procedure',
      'fee' => 800,
    ),
    9 => 
    array (
      'name' => 'Cryotherapy',
      'category' => 'procedure',
      'fee' => 600,
    ),
    10 => 
    array (
      'name' => 'Acne scar treatment (per session)',
      'category' => 'procedure',
      'fee' => 3500,
    ),
    11 => 
    array (
      'name' => 'PRP hair treatment (per session)',
      'category' => 'procedure',
      'fee' => 5000,
    ),
    12 => 
    array (
      'name' => 'Intralesional injection',
      'category' => 'procedure',
      'fee' => 500,
    ),
    13 => 
    array (
      'name' => 'Patch test',
      'category' => 'lab',
      'fee' => 1500,
    ),
    14 => 
    array (
      'name' => 'Skin scraping (KOH) test',
      'category' => 'lab',
      'fee' => 200,
    ),
    15 => 
    array (
      'name' => 'Mole removal',
      'category' => 'procedure',
      'fee' => 1500,
    ),
    16 => 
    array (
      'name' => 'Medical certificate',
      'category' => 'other',
      'fee' => 200,
    ),
  ),
  'inventory_categories' => 
  array (
    0 => 'Topical medicines and creams',
    1 => 'Peel and procedure solutions',
    2 => 'Anaesthetics',
    3 => 'Sutures and dressings',
    4 => 'Disposables and PPE',
    5 => 'Peel solutions and cosmetic consumables',
    6 => 'Laser and device consumables',
    7 => 'Sterilisation supplies',
    8 => 'Biomedical waste bags and sharps containers',
    9 => 'Hand hygiene and disinfectants',
    10 => 'Emergency tray drugs',
  ),
  'expense_categories' => 
  array (
    0 => 'Equipment servicing and calibration',
    1 => 'Biomedical waste disposal',
    2 => 'Laser and device maintenance',
    3 => 'Registration and licence renewals',
    4 => 'Professional indemnity insurance',
  ),
);
