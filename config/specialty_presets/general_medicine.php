<?php

// General Medicine: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return array (
  'departments' => 
  array (
    0 => 
    array (
      'name' => 'General Medicine',
      'description' => 'Consultations for adults',
    ),
    1 => 
    array (
      'name' => 'Family Medicine',
      'description' => 'Care for the whole family',
    ),
    2 => 
    array (
      'name' => 'Diabetes and Lifestyle',
      'description' => 'Diabetes, blood pressure and weight care',
    ),
    3 => 
    array (
      'name' => 'Minor Procedures and Emergency',
      'description' => 'Wound care, sutures and first response',
    ),
    4 => 
    array (
      'name' => 'Preventive Care and Vaccination',
      'description' => 'Check-ups and adult immunisation',
    ),
  ),
  'services' => 
  array (
    0 => 
    array (
      'name' => 'General consultation',
      'category' => 'consultation',
      'fee' => 300,
    ),
    1 => 
    array (
      'name' => 'Follow-up consultation',
      'category' => 'consultation',
      'fee' => 150,
    ),
    2 => 
    array (
      'name' => 'ECG',
      'category' => 'procedure',
      'fee' => 300,
    ),
    3 => 
    array (
      'name' => 'Nebulisation',
      'category' => 'procedure',
      'fee' => 150,
    ),
    4 => 
    array (
      'name' => 'Dressing and minor wound care',
      'category' => 'procedure',
      'fee' => 200,
    ),
    5 => 
    array (
      'name' => 'Injection and drip administration',
      'category' => 'procedure',
      'fee' => 150,
    ),
    6 => 
    array (
      'name' => 'Blood sugar test',
      'category' => 'lab',
      'fee' => 80,
    ),
    7 => 
    array (
      'name' => 'Health check-up package',
      'category' => 'other',
      'fee' => 1500,
    ),
    8 => 
    array (
      'name' => 'Complete blood count',
      'category' => 'lab',
      'fee' => 250,
    ),
    9 => 
    array (
      'name' => 'Haemoglobin test',
      'category' => 'lab',
      'fee' => 80,
    ),
    10 => 
    array (
      'name' => 'Urine routine',
      'category' => 'lab',
      'fee' => 100,
    ),
    11 => 
    array (
      'name' => 'HbA1c',
      'category' => 'lab',
      'fee' => 600,
    ),
    12 => 
    array (
      'name' => 'Lipid profile',
      'category' => 'lab',
      'fee' => 500,
    ),
    13 => 
    array (
      'name' => 'Thyroid profile (TSH)',
      'category' => 'lab',
      'fee' => 350,
    ),
    14 => 
    array (
      'name' => 'Liver function test',
      'category' => 'lab',
      'fee' => 600,
    ),
    15 => 
    array (
      'name' => 'Kidney function test',
      'category' => 'lab',
      'fee' => 500,
    ),
    16 => 
    array (
      'name' => 'Chest X-ray',
      'category' => 'lab',
      'fee' => 400,
    ),
    17 => 
    array (
      'name' => 'Suturing (minor wound)',
      'category' => 'procedure',
      'fee' => 500,
    ),
    18 => 
    array (
      'name' => 'Incision and drainage',
      'category' => 'procedure',
      'fee' => 800,
    ),
    19 => 
    array (
      'name' => 'Vaccination service charge',
      'category' => 'procedure',
      'fee' => 100,
    ),
    20 => 
    array (
      'name' => 'Medical fitness certificate',
      'category' => 'other',
      'fee' => 300,
    ),
    21 => 
    array (
      'name' => 'Medical certificate',
      'category' => 'other',
      'fee' => 200,
    ),
  ),
  'inventory_categories' => 
  array (
    0 => 'Medicines and injectables',
    1 => 'Dressings and consumables',
    2 => 'Disposables and PPE',
    3 => 'Diagnostic strips and reagents',
    4 => 'IV fluids',
    5 => 'Vaccines',
    6 => 'Sterilisation supplies',
    7 => 'Biomedical waste bags and sharps containers',
    8 => 'Hand hygiene and disinfectants',
    9 => 'Emergency tray drugs',
  ),
  'expense_categories' => 
  array (
    0 => 'Biomedical waste disposal',
    1 => 'Laboratory send-out charges',
    2 => 'Vaccine refrigerator maintenance',
    3 => 'Registration and licence renewals',
    4 => 'Professional indemnity insurance',
    5 => 'Equipment servicing and calibration',
  ),
);
