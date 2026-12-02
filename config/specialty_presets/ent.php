<?php

// ENT (ear, nose and throat): starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return array (
  'departments' => 
  array (
    0 => 
    array (
      'name' => 'Otology',
      'description' => 'Ear conditions and hearing',
    ),
    1 => 
    array (
      'name' => 'Rhinology',
      'description' => 'Nose and sinus conditions',
    ),
    2 => 
    array (
      'name' => 'Laryngology',
      'description' => 'Throat and voice conditions',
    ),
    3 => 
    array (
      'name' => 'Audiology and Speech',
      'description' => 'Hearing tests and speech evaluation',
    ),
    4 => 
    array (
      'name' => 'Rhinology and Allergy',
      'description' => 'Nose, sinus and allergy care',
    ),
    5 => 
    array (
      'name' => 'Head and Neck',
      'description' => 'Throat, neck and voice',
    ),
  ),
  'services' => 
  array (
    0 => 
    array (
      'name' => 'ENT consultation',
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
      'name' => 'Nasal endoscopy',
      'category' => 'procedure',
      'fee' => 800,
    ),
    3 => 
    array (
      'name' => 'Ear wax removal',
      'category' => 'procedure',
      'fee' => 400,
    ),
    4 => 
    array (
      'name' => 'Ear microscopy and cleaning',
      'category' => 'procedure',
      'fee' => 600,
    ),
    5 => 
    array (
      'name' => 'Throat and laryngeal endoscopy',
      'category' => 'procedure',
      'fee' => 1000,
    ),
    6 => 
    array (
      'name' => 'Pure tone audiometry',
      'category' => 'lab',
      'fee' => 500,
    ),
    7 => 
    array (
      'name' => 'Tympanometry',
      'category' => 'lab',
      'fee' => 400,
    ),
    8 => 
    array (
      'name' => 'Diagnostic nasal endoscopy',
      'category' => 'procedure',
      'fee' => 1500,
    ),
    9 => 
    array (
      'name' => 'Laryngoscopy',
      'category' => 'procedure',
      'fee' => 1500,
    ),
    10 => 
    array (
      'name' => 'Foreign body removal (ear / nose)',
      'category' => 'procedure',
      'fee' => 800,
    ),
    11 => 
    array (
      'name' => 'Nasal cautery / packing',
      'category' => 'procedure',
      'fee' => 1000,
    ),
    12 => 
    array (
      'name' => 'Pure tone audiometry (PTA)',
      'category' => 'lab',
      'fee' => 600,
    ),
    13 => 
    array (
      'name' => 'Tympanometry (impedance)',
      'category' => 'lab',
      'fee' => 500,
    ),
    14 => 
    array (
      'name' => 'Vertigo manoeuvre (Epley)',
      'category' => 'procedure',
      'fee' => 800,
    ),
    15 => 
    array (
      'name' => 'Speech and voice evaluation',
      'category' => 'consultation',
      'fee' => 800,
    ),
    16 => 
    array (
      'name' => 'X-ray PNS',
      'category' => 'lab',
      'fee' => 400,
    ),
    17 => 
    array (
      'name' => 'Allergy test (skin prick)',
      'category' => 'lab',
      'fee' => 2000,
    ),
    18 => 
    array (
      'name' => 'Medical certificate',
      'category' => 'other',
      'fee' => 200,
    ),
  ),
  'inventory_categories' => 
  array (
    0 => 'Ear and nasal drops and sprays',
    1 => 'Endoscope consumables',
    2 => 'Dressings and packing',
    3 => 'Disposables and PPE',
    4 => 'Audiology consumables',
    5 => 'Endoscope disinfection supplies',
    6 => 'Hearing aid accessories',
    7 => 'Ear and nasal packing materials',
    8 => 'Sterilisation supplies',
    9 => 'Biomedical waste bags and sharps containers',
    10 => 'Hand hygiene and disinfectants',
    11 => 'Emergency tray drugs',
  ),
  'expense_categories' => 
  array (
    0 => 'Equipment servicing and calibration',
    1 => 'Biomedical waste disposal',
    2 => 'Endoscope and audiometer calibration',
    3 => 'Registration and licence renewals',
    4 => 'Professional indemnity insurance',
  ),
);
