<?php

/*
| Physiotherapy assessment template ("Structured template + tracker"). The therapy plan and the session tracker (planned sessions,
| per-session pain before/after, modalities, exercises, notes and the pain-progress chart) are separate records: see TherapyService.
| `modalities` below is the pick-list offered when a session is logged.
*/
return [
    'key' => 'physiotherapy',
    'version' => 1,
    'title' => 'Physiotherapy assessment',
    'modalities' => [
        'Hot pack', 'Cold pack', 'TENS', 'Ultrasound', 'IFT', 'Short-wave diathermy', 'Traction', 'Manual therapy', 'Mobilisation', 'Dry needling', 'Taping', 'Wax bath',
    ],
    'sections' => [
        ['key' => 'assessment', 'title' => 'Assessment', 'columns' => 2, 'fields' => [
            ['key' => 'body_region', 'type' => 'select', 'label' => 'Body region', 'required' => true, 'options' => [
                'neck' => 'Neck / cervical spine', 'shoulder' => 'Shoulder', 'elbow' => 'Elbow', 'wrist_hand' => 'Wrist and hand', 'upper_back' => 'Upper back / thoracic spine',
                'lower_back' => 'Lower back / lumbar spine', 'hip' => 'Hip', 'knee' => 'Knee', 'ankle_foot' => 'Ankle and foot', 'neuro' => 'Neurological', 'other' => 'Other',
            ]],
            ['key' => 'side', 'type' => 'select', 'label' => 'Side', 'options' => ['right' => 'Right', 'left' => 'Left', 'both' => 'Both', 'central' => 'Central']],
            ['key' => 'pain_rest', 'type' => 'integer', 'label' => 'Pain at rest', 'unit' => '0-10', 'min' => 0, 'max' => 10, 'required' => true],
            ['key' => 'pain_activity', 'type' => 'integer', 'label' => 'Pain on activity', 'unit' => '0-10', 'min' => 0, 'max' => 10],
        ]],
        ['key' => 'history', 'title' => 'History and findings', 'columns' => 1, 'fields' => [
            ['key' => 'complaint', 'type' => 'textarea', 'label' => 'Complaint and history', 'required' => true, 'maxlength' => 3000],
            ['key' => 'rom', 'type' => 'rows', 'label' => 'Range of motion and strength', 'max_rows' => 20, 'help' => 'One line per joint and side: movement angle in degrees and muscle strength 0-5 (Oxford scale)', 'rows' => [
                ['key' => 'joint', 'label' => 'Joint / movement', 'type' => 'text', 'required' => true, 'maxlength' => 100],
                ['key' => 'side', 'label' => 'Side', 'type' => 'select', 'options' => ['right' => 'Right', 'left' => 'Left', 'both' => 'Both']],
                ['key' => 'rom_degrees', 'label' => 'ROM', 'type' => 'integer', 'unit' => '°', 'min' => 0, 'max' => 360],
                ['key' => 'strength', 'label' => 'Strength', 'type' => 'integer', 'unit' => '0-5', 'min' => 0, 'max' => 5],
                ['key' => 'note', 'label' => 'Note', 'type' => 'text', 'maxlength' => 200],
            ]],
            ['key' => 'functional_limits', 'type' => 'textarea', 'label' => 'Functional limits', 'maxlength' => 3000],
            ['key' => 'goals', 'type' => 'textarea', 'label' => 'Goals', 'maxlength' => 3000],
            ['key' => 'diagnosis', 'type' => 'textarea', 'label' => 'Physiotherapy diagnosis', 'required' => true, 'maxlength' => 2000],
            ['key' => 'plan', 'type' => 'textarea', 'label' => 'Plan', 'maxlength' => 3000],
        ]],
    ],
];
