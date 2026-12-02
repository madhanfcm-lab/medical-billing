<?php

// Orthopaedics: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return array (
  'departments' => 
  array (
    0 => 
    array (
      'name' => 'Joint Care',
      'description' => 'Knee, hip and shoulder conditions',
    ),
    1 => 
    array (
      'name' => 'Spine Care',
      'description' => 'Back and neck conditions',
    ),
    2 => 
    array (
      'name' => 'Fracture and Trauma Care',
      'description' => 'Injuries and fractures',
    ),
    3 => 
    array (
      'name' => 'Trauma and Fracture Care',
      'description' => 'Fractures, sprains and injuries',
    ),
    4 => 
    array (
      'name' => 'Spine and Joint Care',
      'description' => 'Back, neck, knee and hip problems',
    ),
    5 => 
    array (
      'name' => 'Plaster Room',
      'description' => 'Casts, slabs and splints',
    ),
  ),
  'services' => 
  array (
    0 => 
    array (
      'name' => 'Orthopaedic consultation',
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
      'name' => 'Plaster cast application',
      'category' => 'procedure',
      'fee' => 1200,
    ),
    3 => 
    array (
      'name' => 'Splint or brace fitting',
      'category' => 'procedure',
      'fee' => 800,
    ),
    4 => 
    array (
      'name' => 'Joint injection',
      'category' => 'procedure',
      'fee' => 1500,
    ),
    5 => 
    array (
      'name' => 'Dressing and suture removal',
      'category' => 'procedure',
      'fee' => 250,
    ),
    6 => 
    array (
      'name' => 'X-ray (per view)',
      'category' => 'lab',
      'fee' => 300,
    ),
    7 => 
    array (
      'name' => 'Slab / splint application',
      'category' => 'procedure',
      'fee' => 600,
    ),
    8 => 
    array (
      'name' => 'Cast removal',
      'category' => 'procedure',
      'fee' => 300,
    ),
    9 => 
    array (
      'name' => 'Fracture reduction (closed)',
      'category' => 'procedure',
      'fee' => 3000,
    ),
    10 => 
    array (
      'name' => 'Joint aspiration',
      'category' => 'procedure',
      'fee' => 800,
    ),
    11 => 
    array (
      'name' => 'Intra-articular injection',
      'category' => 'procedure',
      'fee' => 1500,
    ),
    12 => 
    array (
      'name' => 'Dry needling / trigger point injection',
      'category' => 'procedure',
      'fee' => 600,
    ),
    13 => 
    array (
      'name' => 'Brace or support fitting',
      'category' => 'procedure',
      'fee' => 500,
    ),
    14 => 
    array (
      'name' => 'Suture removal',
      'category' => 'procedure',
      'fee' => 150,
    ),
    15 => 
    array (
      'name' => 'Medical certificate',
      'category' => 'other',
      'fee' => 200,
    ),
  ),
  'inventory_categories' => 
  array (
    0 => 'Plaster and cast materials',
    1 => 'Splints, braces and supports',
    2 => 'Injectables',
    3 => 'Dressings and sutures',
    4 => 'Disposables and PPE',
    5 => 'Plaster of Paris and cast materials',
    6 => 'X-ray consumables',
    7 => 'Injectables for joints',
    8 => 'Sterilisation supplies',
    9 => 'Biomedical waste bags and sharps containers',
    10 => 'Hand hygiene and disinfectants',
    11 => 'Emergency tray drugs',
  ),
  'expense_categories' => 
  array (
    0 => 'Equipment servicing and calibration',
    1 => 'Biomedical waste disposal',
    2 => 'Radiation safety (TLD badge and QA)',
    3 => 'Registration and licence renewals',
    4 => 'Professional indemnity insurance',
  ),
);
