<?php

/*
| Eye care consultation template ("Structured template"): acuity, refraction, IOP, slit-lamp, fundus, diagnosis and a spectacle prescription
| that has its own printable view. Paired fields store `<key>_r` and `<key>_l`.
*/
$acuity = ['6/5' => '6/5', '6/6' => '6/6', '6/9' => '6/9', '6/12' => '6/12', '6/18' => '6/18', '6/24' => '6/24', '6/36' => '6/36', '6/60' => '6/60', '3/60' => '3/60', '1/60' => '1/60', 'CF' => 'Counts fingers', 'HM' => 'Hand movements', 'PL' => 'Perceives light', 'NPL' => 'No light perception'];
$eyes = ['r' => 'Right eye', 'l' => 'Left eye'];

return [
    'key' => 'eye_care',
    'version' => 1,
    'title' => 'Eye consultation',
    'spectacle' => true,
    'sections' => [
        ['key' => 'acuity', 'title' => 'Visual acuity', 'columns' => 1, 'fields' => [
            ['key' => 'va_unaided', 'pair' => $eyes, 'type' => 'select', 'label' => 'Unaided', 'options' => $acuity],
            ['key' => 'va_glasses', 'pair' => $eyes, 'type' => 'select', 'label' => 'With glasses', 'options' => $acuity],
            ['key' => 'va_pinhole', 'pair' => $eyes, 'type' => 'select', 'label' => 'Pinhole', 'options' => $acuity],
        ]],
        ['key' => 'refraction', 'title' => 'Refraction', 'columns' => 1, 'fields' => [
            ['key' => 'ref_sph', 'pair' => $eyes, 'type' => 'number', 'label' => 'Sphere', 'unit' => 'D', 'min' => -25, 'max' => 25, 'decimals' => 2, 'step' => 0.25, 'placeholder' => '-1.25'],
            ['key' => 'ref_cyl', 'pair' => $eyes, 'type' => 'number', 'label' => 'Cylinder', 'unit' => 'D', 'min' => -10, 'max' => 10, 'decimals' => 2, 'step' => 0.25],
            ['key' => 'ref_axis', 'pair' => $eyes, 'type' => 'integer', 'label' => 'Axis', 'unit' => '°', 'min' => 0, 'max' => 180, 'required_with' => ['ref_cyl']],
            ['key' => 'ref_add', 'pair' => $eyes, 'type' => 'number', 'label' => 'Near add', 'unit' => 'D', 'min' => 0, 'max' => 4, 'decimals' => 2, 'step' => 0.25],
            ['key' => 'iop', 'pair' => $eyes, 'type' => 'integer', 'label' => 'Eye pressure (IOP)', 'unit' => 'mmHg', 'min' => 1, 'max' => 80],
        ]],
        ['key' => 'exam', 'title' => 'Examination', 'columns' => 1, 'fields' => [
            ['key' => 'complaint', 'type' => 'textarea', 'label' => 'Complaint', 'maxlength' => 2000],
            ['key' => 'slit_lamp', 'type' => 'textarea', 'label' => 'Slit-lamp', 'maxlength' => 3000],
            ['key' => 'fundus', 'type' => 'textarea', 'label' => 'Fundus', 'maxlength' => 3000],
            ['key' => 'diagnosis', 'type' => 'textarea', 'label' => 'Diagnosis', 'required' => true, 'maxlength' => 2000],
            ['key' => 'plan', 'type' => 'textarea', 'label' => 'Plan and advice', 'maxlength' => 3000],
        ]],
        ['key' => 'spectacle', 'title' => 'Spectacle prescription', 'columns' => 1, 'fields' => [
            ['key' => 'spec_sph', 'pair' => $eyes, 'type' => 'number', 'label' => 'Sphere', 'unit' => 'D', 'min' => -25, 'max' => 25, 'decimals' => 2, 'step' => 0.25],
            ['key' => 'spec_cyl', 'pair' => $eyes, 'type' => 'number', 'label' => 'Cylinder', 'unit' => 'D', 'min' => -10, 'max' => 10, 'decimals' => 2, 'step' => 0.25],
            ['key' => 'spec_axis', 'pair' => $eyes, 'type' => 'integer', 'label' => 'Axis', 'unit' => '°', 'min' => 0, 'max' => 180, 'required_with' => ['spec_cyl']],
            ['key' => 'spec_add', 'pair' => $eyes, 'type' => 'number', 'label' => 'Near add', 'unit' => 'D', 'min' => 0, 'max' => 4, 'decimals' => 2, 'step' => 0.25],
            ['key' => 'spec_pd', 'type' => 'number', 'label' => 'Pupillary distance', 'unit' => 'mm', 'min' => 40, 'max' => 90, 'decimals' => 1, 'step' => 0.5],
            ['key' => 'spec_lens', 'type' => 'select', 'label' => 'Lens type', 'options' => ['single' => 'Single vision', 'bifocal' => 'Bifocal', 'progressive' => 'Progressive']],
            ['key' => 'spec_notes', 'type' => 'textarea', 'label' => 'Spectacle notes', 'maxlength' => 500, 'help' => 'Coatings, tint, wear instructions'],
            ['key' => 'spec_review_date', 'type' => 'date', 'label' => 'Review on', 'min_date' => 'today'],
        ]],
    ],
];
