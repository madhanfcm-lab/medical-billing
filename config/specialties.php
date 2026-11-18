<?php

// Specialty registry: labels and the honest implementation level of each specialty (docs/transformation/PLAN.md section 5).
// This file is a registry only; behaviour lives in App\Services\SpecialtyService and the modules themselves.
return [
    // Modules that existed before specialties did. An organization whose specialty has not been confirmed by a super
    // admin keeps them (section 5.1), so nothing an existing clinic uses is hidden before review.
    'legacy' => ['dental'],

    'registry' => [
        'general_medicine' => ['label' => 'General Medicine', 'level' => 'Structured template'],
        'dental' => ['label' => 'Dental', 'level' => 'Full module'],
        'physiotherapy' => ['label' => 'Physiotherapy', 'level' => 'Structured template + tracker'],
        'eye_care' => ['label' => 'Eye care', 'level' => 'Structured template'],
        'dermatology' => ['label' => 'Dermatology', 'level' => 'Structured template'],
        'ent' => ['label' => 'ENT', 'level' => 'Basic template (extensible)'],
        'orthopaedics' => ['label' => 'Orthopaedics', 'level' => 'Basic template (extensible)'],
        'paediatrics' => ['label' => 'Paediatrics', 'level' => 'Basic template (extensible)'],
        'gynaecology' => ['label' => 'Gynaecology', 'level' => 'Basic template (extensible)'],
        'custom' => ['label' => 'Custom', 'level' => 'Basic template (extensible)'],
    ],
];
