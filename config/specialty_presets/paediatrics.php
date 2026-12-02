<?php

// Paediatrics: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return array (
  'departments' => 
  array (
    0 => 
    array (
      'name' => 'General Paediatrics',
      'description' => 'Illness and growth in infants, children and teenagers',
    ),
    1 => 
    array (
      'name' => 'Immunisation',
      'description' => 'Vaccination and well-baby visits',
    ),
    2 => 
    array (
      'name' => 'Child Development',
      'description' => 'Growth, learning and behaviour',
    ),
    3 => 
    array (
      'name' => 'Newborn Care',
      'description' => 'Newborn check-ups and feeding advice',
    ),
  ),
  'services' => 
  array (
    0 => 
    array (
      'name' => 'Paediatric consultation',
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
      'name' => 'Newborn and well-baby check',
      'category' => 'consultation',
      'fee' => 500,
    ),
    3 => 
    array (
      'name' => 'Vaccine administration charge',
      'category' => 'procedure',
      'fee' => 100,
    ),
    4 => 
    array (
      'name' => 'Nebulisation',
      'category' => 'procedure',
      'fee' => 150,
    ),
    5 => 
    array (
      'name' => 'Growth and development assessment',
      'category' => 'procedure',
      'fee' => 800,
    ),
    6 => 
    array (
      'name' => 'Blood sugar test',
      'category' => 'lab',
      'fee' => 80,
    ),
    7 => 
    array (
      'name' => 'Newborn check-up',
      'category' => 'consultation',
      'fee' => 400,
    ),
    8 => 
    array (
      'name' => 'Developmental screening',
      'category' => 'consultation',
      'fee' => 600,
    ),
    9 => 
    array (
      'name' => 'Vaccination service charge',
      'category' => 'procedure',
      'fee' => 100,
    ),
    10 => 
    array (
      'name' => 'Neonatal jaundice check',
      'category' => 'procedure',
      'fee' => 300,
    ),
    11 => 
    array (
      'name' => 'ORS / IV hydration (day care)',
      'category' => 'procedure',
      'fee' => 500,
    ),
    12 => 
    array (
      'name' => 'Nebulisation (child)',
      'category' => 'procedure',
      'fee' => 150,
    ),
    13 => 
    array (
      'name' => 'Certificate for school or daycare',
      'category' => 'other',
      'fee' => 100,
    ),
    14 => 
    array (
      'name' => 'Haemoglobin test',
      'category' => 'lab',
      'fee' => 80,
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
    0 => 'Vaccines (cold chain)',
    1 => 'Medicines and syrups',
    2 => 'Dressings and consumables',
    3 => 'Disposables and PPE',
    4 => 'Growth monitoring supplies',
    5 => 'Paediatric syrups and drops',
    6 => 'Paediatric disposables',
    7 => 'Nutrition supplements',
    8 => 'Sterilisation supplies',
    9 => 'Biomedical waste bags and sharps containers',
    10 => 'Hand hygiene and disinfectants',
    11 => 'Emergency tray drugs',
  ),
  'expense_categories' => 
  array (
    0 => 'Cold chain maintenance',
    1 => 'Biomedical waste disposal',
    2 => 'Vaccine refrigerator and cold-chain maintenance',
    3 => 'Registration and licence renewals',
    4 => 'Professional indemnity insurance',
    5 => 'Equipment servicing and calibration',
  ),
);
