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
    5 => 
    array (
      'name' => 'Periodontics',
      'description' => 'Gum care and deep cleaning',
    ),
    6 => 
    array (
      'name' => 'Prosthodontics',
      'description' => 'Dentures, bridges and crowns',
    ),
    7 => 
    array (
      'name' => 'Oral Medicine and Radiology',
      'description' => 'Diagnosis and dental X-rays',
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
    9 => 
    array (
      'name' => 'Composite (tooth-coloured) filling',
      'category' => 'procedure',
      'fee' => 1500,
    ),
    10 => 
    array (
      'name' => 'Gum treatment (deep cleaning)',
      'category' => 'procedure',
      'fee' => 2500,
    ),
    11 => 
    array (
      'name' => 'Complete denture',
      'category' => 'procedure',
      'fee' => 12000,
    ),
    12 => 
    array (
      'name' => 'Partial denture',
      'category' => 'procedure',
      'fee' => 6000,
    ),
    13 => 
    array (
      'name' => 'Fixed bridge (per unit)',
      'category' => 'procedure',
      'fee' => 5000,
    ),
    14 => 
    array (
      'name' => 'Wisdom tooth surgical removal',
      'category' => 'procedure',
      'fee' => 3500,
    ),
    15 => 
    array (
      'name' => 'Abscess drainage',
      'category' => 'procedure',
      'fee' => 800,
    ),
    16 => 
    array (
      'name' => 'Fluoride application',
      'category' => 'procedure',
      'fee' => 500,
    ),
    17 => 
    array (
      'name' => 'Pit and fissure sealant (per tooth)',
      'category' => 'procedure',
      'fee' => 600,
    ),
    18 => 
    array (
      'name' => 'Pulpectomy (child tooth)',
      'category' => 'procedure',
      'fee' => 1500,
    ),
    19 => 
    array (
      'name' => 'Metal braces (full course)',
      'category' => 'procedure',
      'fee' => 35000,
    ),
    20 => 
    array (
      'name' => 'Clear aligners (full course)',
      'category' => 'procedure',
      'fee' => 80000,
    ),
    21 => 
    array (
      'name' => 'Dental X-ray (OPG)',
      'category' => 'lab',
      'fee' => 500,
    ),
    22 => 
    array (
      'name' => 'Retainer',
      'category' => 'procedure',
      'fee' => 3000,
    ),
    23 => 
    array (
      'name' => 'Medical certificate',
      'category' => 'other',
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
    6 => 'Prosthodontic materials',
    7 => 'Periodontal supplies',
    8 => 'Dental X-ray consumables',
    9 => 'Sterilisation supplies',
    10 => 'Biomedical waste bags and sharps containers',
    11 => 'Hand hygiene and disinfectants',
    12 => 'Emergency tray drugs',
  ),
  'expense_categories' => 
  array (
    0 => 'Dental lab charges',
    1 => 'Biomedical waste disposal',
    2 => 'Radiation safety (TLD badge and QA)',
    3 => 'Registration and licence renewals',
    4 => 'Professional indemnity insurance',
    5 => 'Equipment servicing and calibration',
  ),
);
