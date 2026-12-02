<?php

// Eye care: starting configuration. Configuration only, never sample patients or invoices.
// Fees are starting values the clinic is expected to edit under Masters > Services.
return array (
  'departments' => 
  array (
    0 => 
    array (
      'name' => 'Comprehensive Ophthalmology',
      'description' => 'Eye examinations and common eye conditions',
    ),
    1 => 
    array (
      'name' => 'Optometry and Refraction',
      'description' => 'Vision testing and spectacle prescriptions',
    ),
    2 => 
    array (
      'name' => 'Cataract and Retina',
      'description' => 'Cataract assessment and retinal care',
    ),
    3 => 
    array (
      'name' => 'Optometry',
      'description' => 'Eye tests and spectacles',
    ),
    4 => 
    array (
      'name' => 'Retina and Glaucoma',
      'description' => 'Retina, pressure and optic nerve care',
    ),
    5 => 
    array (
      'name' => 'Contact Lens and Low Vision',
      'description' => 'Contact lens fitting and vision aids',
    ),
    6 => 
    array (
      'name' => 'Paediatric Ophthalmology',
      'description' => 'Squint and children\'s eye care',
    ),
  ),
  'services' => 
  array (
    0 => 
    array (
      'name' => 'Eye consultation',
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
      'name' => 'Refraction and spectacle prescription',
      'category' => 'procedure',
      'fee' => 300,
    ),
    3 => 
    array (
      'name' => 'Intraocular pressure (IOP) check',
      'category' => 'procedure',
      'fee' => 200,
    ),
    4 => 
    array (
      'name' => 'Dilated fundus examination',
      'category' => 'procedure',
      'fee' => 400,
    ),
    5 => 
    array (
      'name' => 'Contact lens fitting',
      'category' => 'procedure',
      'fee' => 600,
    ),
    6 => 
    array (
      'name' => 'Visual field test',
      'category' => 'lab',
      'fee' => 800,
    ),
    7 => 
    array (
      'name' => 'OCT scan',
      'category' => 'lab',
      'fee' => 1500,
    ),
    8 => 
    array (
      'name' => 'Refraction (spectacle prescription)',
      'category' => 'consultation',
      'fee' => 200,
    ),
    9 => 
    array (
      'name' => 'Intraocular pressure (tonometry)',
      'category' => 'procedure',
      'fee' => 200,
    ),
    10 => 
    array (
      'name' => 'Fundus examination',
      'category' => 'procedure',
      'fee' => 400,
    ),
    11 => 
    array (
      'name' => 'Visual field test (perimetry)',
      'category' => 'lab',
      'fee' => 800,
    ),
    12 => 
    array (
      'name' => 'Lacrimal duct syringing',
      'category' => 'procedure',
      'fee' => 300,
    ),
    13 => 
    array (
      'name' => 'Corneal foreign body removal',
      'category' => 'procedure',
      'fee' => 500,
    ),
    14 => 
    array (
      'name' => 'Colour vision test',
      'category' => 'lab',
      'fee' => 150,
    ),
    15 => 
    array (
      'name' => 'Minor lid procedure (chalazion)',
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
    0 => 'Eye drops and ointments',
    1 => 'Contact lens trial sets',
    2 => 'Spectacle frames and lenses',
    3 => 'Diagnostic consumables',
    4 => 'Disposables and PPE',
    5 => 'Diagnostic dyes and dilating drops',
    6 => 'Contact lenses and solutions',
    7 => 'Sterilisation supplies',
    8 => 'Biomedical waste bags and sharps containers',
    9 => 'Hand hygiene and disinfectants',
    10 => 'Emergency tray drugs',
  ),
  'expense_categories' => 
  array (
    0 => 'Equipment servicing and calibration',
    1 => 'Optical lab charges',
    2 => 'Registration and licence renewals',
    3 => 'Professional indemnity insurance',
    4 => 'Biomedical waste disposal',
  ),
);
