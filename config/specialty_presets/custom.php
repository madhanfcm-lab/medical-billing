<?php

// Custom: a neutral starting point for a clinic whose specialty is not in the list. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return array (
  'departments' => 
  array (
    0 => 
    array (
      'name' => 'Consultation',
      'description' => 'Consultations and follow-ups',
    ),
    1 => 
    array (
      'name' => 'Procedures',
      'description' => 'Treatments and procedures',
    ),
  ),
  'services' => 
  array (
    0 => 
    array (
      'name' => 'Consultation',
      'category' => 'consultation',
      'fee' => 400,
    ),
    1 => 
    array (
      'name' => 'Follow-up consultation',
      'category' => 'consultation',
      'fee' => 200,
    ),
    2 => 
    array (
      'name' => 'Procedure (minor)',
      'category' => 'procedure',
      'fee' => 1000,
    ),
    3 => 
    array (
      'name' => 'Laboratory or diagnostic test',
      'category' => 'lab',
      'fee' => 500,
    ),
    4 => 
    array (
      'name' => 'Medical certificate',
      'category' => 'other',
      'fee' => 200,
    ),
  ),
  'inventory_categories' => 
  array (
    0 => 'Medicines and consumables',
    1 => 'Disposables and PPE',
    2 => 'Equipment accessories',
    3 => 'Sterilisation supplies',
    4 => 'Biomedical waste bags and sharps containers',
    5 => 'Hand hygiene and disinfectants',
    6 => 'Emergency tray drugs',
  ),
  'expense_categories' => 
  array (
    0 => 'Equipment servicing and calibration',
    1 => 'Registration and licence renewals',
    2 => 'Professional indemnity insurance',
    3 => 'Biomedical waste disposal',
  ),
);
