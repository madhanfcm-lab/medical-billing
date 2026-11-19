<?php

// Dental: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return array (
  'departments' => 
  array (
    0 => 
    array (
      'name' => 'General Dentistry',
      'description' => 'Check-ups, cleaning and fillings',
    ),
    1 => 
    array (
      'name' => 'Endodontics',
      'description' => 'Root canal treatment',
    ),
    2 => 
    array (
      'name' => 'Orthodontics',
      'description' => 'Braces and aligners',
    ),
    3 => 
    array (
      'name' => 'Oral Surgery',
      'description' => 'Extractions and implants',
    ),
    4 => 
    array (
      'name' => 'Paediatric Dentistry',
      'description' => 'Dental care for children',
    ),
  ),
  'services' => 
  array (
    0 => 
    array (
      'name' => 'Dental consultation',
      'category' => 'consultation',
      'fee' => 300,
    ),
    1 => 
    array (
      'name' => 'Scaling and polishing',
      'category' => 'procedure',
      'fee' => 1200,
    ),
    2 => 
    array (
      'name' => 'Tooth filling',
      'category' => 'procedure',
      'fee' => 1000,
    ),
    3 => 
    array (
      'name' => 'Root canal treatment',
      'category' => 'procedure',
      'fee' => 5000,
    ),
    4 => 
    array (
      'name' => 'Tooth extraction',
      'category' => 'procedure',
      'fee' => 800,
    ),
    5 => 
    array (
      'name' => 'Dental crown',
      'category' => 'procedure',
      'fee' => 6000,
    ),
    6 => 
    array (
      'name' => 'Dental implant',
      'category' => 'procedure',
      'fee' => 30000,
    ),
    7 => 
    array (
      'name' => 'Teeth whitening',
      'category' => 'procedure',
      'fee' => 6000,
    ),
    8 => 
    array (
      'name' => 'Dental X-ray (IOPA)',
      'category' => 'lab',
      'fee' => 200,
    ),
  ),
  'inventory_categories' => 
  array (
    0 => 'Restorative materials',
    1 => 'Endodontic supplies',
    2 => 'Anaesthetics',
    3 => 'Disposables and PPE',
    4 => 'Impression and lab materials',
    5 => 'Orthodontic supplies',
  ),
  'expense_categories' => 
  array (
    0 => 'Dental lab charges',
    1 => 'Biomedical waste disposal',
  ),
);
