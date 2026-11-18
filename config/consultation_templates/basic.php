<?php

/*
| The basic template ("Basic template (extensible)"): complaint, history, examination, diagnosis, plan. Every specialty listed in
| `applies_to` that has no file of its own uses it. It is NOT a full specialty module. To give a specialty a real template, drop
| config/consultation_templates/<specialty key>.php next to this file (see docs/phase-b1-consultations.md): that file then wins.
*/
return [
    'key' => 'basic',
    'version' => 1,
    'title' => 'Consultation',   // replaced by "<Specialty> consultation"
    'applies_to' => ['ent', 'orthopaedics', 'paediatrics', 'gynaecology', 'custom'],
    'sections' => [
        ['key' => 'consultation', 'title' => 'Consultation', 'columns' => 1, 'fields' => [
            ['key' => 'complaint', 'type' => 'textarea', 'label' => 'Complaint', 'required' => true, 'maxlength' => 2000],
            ['key' => 'history', 'type' => 'textarea', 'label' => 'History', 'maxlength' => 5000],
            ['key' => 'examination', 'type' => 'textarea', 'label' => 'Examination', 'maxlength' => 5000],
            ['key' => 'diagnosis', 'type' => 'textarea', 'label' => 'Diagnosis', 'required' => true, 'maxlength' => 2000],
            ['key' => 'plan', 'type' => 'textarea', 'label' => 'Plan', 'maxlength' => 3000],
        ]],
    ],
];
