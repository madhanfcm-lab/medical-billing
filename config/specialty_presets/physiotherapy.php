<?php

// Physiotherapy: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return array (
  'departments' => 
  array (
    0 => 
    array (
      'name' => 'Musculoskeletal Physiotherapy',
      'description' => 'Back, neck, joint and muscle problems',
    ),
    1 => 
    array (
      'name' => 'Neurological Rehabilitation',
      'description' => 'Stroke and nerve-related rehabilitation',
    ),
    2 => 
    array (
      'name' => 'Sports and Post-operative Rehabilitation',
      'description' => 'Return to activity after injury or surgery',
    ),
    3 => 
    array (
      'name' => 'Paediatric Physiotherapy',
      'description' => 'Therapy for children',
    ),
    4 => 
    array (
      'name' => 'Cardio-respiratory Physiotherapy',
      'description' => 'Chest and breathing rehabilitation',
    ),
    5 => 
    array (
      'name' => 'Women\'s Health Physiotherapy',
      'description' => 'Pregnancy and pelvic floor care',
    ),
  ),
  'services' => 
  array (
    0 => 
    array (
      'name' => 'Physiotherapy assessment',
      'category' => 'consultation',
      'fee' => 500,
    ),
    1 => 
    array (
      'name' => 'Follow-up assessment',
      'category' => 'consultation',
      'fee' => 300,
    ),
    2 => 
    array (
      'name' => 'Physiotherapy session',
      'category' => 'procedure',
      'fee' => 600,
    ),
    3 => 
    array (
      'name' => 'Electrotherapy session (TENS / ultrasound)',
      'category' => 'procedure',
      'fee' => 300,
    ),
    4 => 
    array (
      'name' => 'Manual therapy session',
      'category' => 'procedure',
      'fee' => 800,
    ),
    5 => 
    array (
      'name' => 'Exercise therapy session',
      'category' => 'procedure',
      'fee' => 500,
    ),
    6 => 
    array (
      'name' => 'Home visit session',
      'category' => 'procedure',
      'fee' => 1000,
    ),
    7 => 
    array (
      'name' => 'Session package (10 sessions)',
      'category' => 'other',
      'fee' => 5000,
    ),
    8 => 
    array (
      'name' => 'Ultrasound therapy',
      'category' => 'procedure',
      'fee' => 300,
    ),
    9 => 
    array (
      'name' => 'Interferential therapy (IFT)',
      'category' => 'procedure',
      'fee' => 300,
    ),
    10 => 
    array (
      'name' => 'Traction session',
      'category' => 'procedure',
      'fee' => 400,
    ),
    11 => 
    array (
      'name' => 'Dry needling session',
      'category' => 'procedure',
      'fee' => 600,
    ),
    12 => 
    array (
      'name' => 'Kinesio taping',
      'category' => 'procedure',
      'fee' => 300,
    ),
    13 => 
    array (
      'name' => 'Wax therapy',
      'category' => 'procedure',
      'fee' => 200,
    ),
    14 => 
    array (
      'name' => 'Gait and posture analysis',
      'category' => 'consultation',
      'fee' => 800,
    ),
    15 => 
    array (
      'name' => 'Paediatric physiotherapy session',
      'category' => 'procedure',
      'fee' => 700,
    ),
    16 => 
    array (
      'name' => 'Stroke rehabilitation session',
      'category' => 'procedure',
      'fee' => 800,
    ),
    17 => 
    array (
      'name' => 'Medical certificate',
      'category' => 'other',
      'fee' => 200,
    ),
  ),
  'inventory_categories' => 
  array (
    0 => 'Taping and bandages',
    1 => 'Electrode pads and gels',
    2 => 'Exercise bands and balls',
    3 => 'Hot and cold packs',
    4 => 'Disposables and linen',
    5 => 'Sterilisation supplies',
    6 => 'Biomedical waste bags and sharps containers',
    7 => 'Hand hygiene and disinfectants',
    8 => 'Emergency tray drugs',
  ),
  'expense_categories' => 
  array (
    0 => 'Equipment servicing and calibration',
    1 => 'Linen and laundry',
    2 => 'Registration and licence renewals',
    3 => 'Professional indemnity insurance',
    4 => 'Biomedical waste disposal',
  ),
);
