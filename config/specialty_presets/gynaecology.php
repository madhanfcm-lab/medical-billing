<?php

// Gynaecology: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return array (
  'departments' => 
  array (
    0 => 
    array (
      'name' => 'Gynaecology',
      'description' => 'Women’s health and menstrual problems',
    ),
    1 => 
    array (
      'name' => 'Antenatal Care',
      'description' => 'Care during pregnancy',
    ),
    2 => 
    array (
      'name' => 'Family Planning',
      'description' => 'Contraception and fertility advice',
    ),
    3 => 
    array (
      'name' => 'Antenatal and Obstetrics',
      'description' => 'Pregnancy care and delivery planning',
    ),
    4 => 
    array (
      'name' => 'Fertility and Menstrual Health',
      'description' => 'Cycle problems and fertility advice',
    ),
  ),
  'services' => 
  array (
    0 => 
    array (
      'name' => 'Gynaecology consultation',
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
      'name' => 'Antenatal visit',
      'category' => 'consultation',
      'fee' => 400,
    ),
    3 => 
    array (
      'name' => 'Pap smear',
      'category' => 'procedure',
      'fee' => 800,
    ),
    4 => 
    array (
      'name' => 'Contraceptive counselling and insertion',
      'category' => 'procedure',
      'fee' => 1000,
    ),
    5 => 
    array (
      'name' => 'Pelvic ultrasound',
      'category' => 'lab',
      'fee' => 1000,
    ),
    6 => 
    array (
      'name' => 'Obstetric ultrasound',
      'category' => 'lab',
      'fee' => 1200,
    ),
    7 => 
    array (
      'name' => 'Urine pregnancy test',
      'category' => 'lab',
      'fee' => 100,
    ),
    8 => 
    array (
      'name' => 'Colposcopy',
      'category' => 'procedure',
      'fee' => 1500,
    ),
    9 => 
    array (
      'name' => 'Antenatal check-up',
      'category' => 'consultation',
      'fee' => 300,
    ),
    10 => 
    array (
      'name' => 'Postnatal check-up',
      'category' => 'consultation',
      'fee' => 300,
    ),
    11 => 
    array (
      'name' => 'Antenatal profile (blood tests)',
      'category' => 'lab',
      'fee' => 1500,
    ),
    12 => 
    array (
      'name' => 'IUCD insertion',
      'category' => 'procedure',
      'fee' => 1500,
    ),
    13 => 
    array (
      'name' => 'IUCD removal',
      'category' => 'procedure',
      'fee' => 500,
    ),
    14 => 
    array (
      'name' => 'Endometrial biopsy',
      'category' => 'procedure',
      'fee' => 2000,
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
    0 => 'Medicines and supplements',
    1 => 'Contraceptives',
    2 => 'Screening consumables',
    3 => 'Ultrasound consumables',
    4 => 'Disposables and PPE',
    5 => 'Contraceptives (IUCD, pills)',
    6 => 'Antenatal supplements',
    7 => 'Pap smear and sampling kits',
    8 => 'Ultrasound gel and probe covers',
    9 => 'Sterilisation supplies',
    10 => 'Biomedical waste bags and sharps containers',
    11 => 'Hand hygiene and disinfectants',
    12 => 'Emergency tray drugs',
  ),
  'expense_categories' => 
  array (
    0 => 'Equipment servicing and calibration',
    1 => 'Biomedical waste disposal',
    2 => 'PCPNDT registration and Form F stationery',
    3 => 'Ultrasound machine servicing',
    4 => 'Registration and licence renewals',
    5 => 'Professional indemnity insurance',
  ),
);
