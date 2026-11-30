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
        ['key' => 'vitals', 'title' => 'Vitals', 'columns' => 4, 'fields' => [
            ['key' => 'bp_sys', 'type' => 'integer', 'label' => 'BP systolic', 'unit' => 'mmHg', 'min' => 50, 'max' => 260, 'required_with' => ['bp_dia'], 'placeholder' => '120'],
            ['key' => 'bp_dia', 'type' => 'integer', 'label' => 'BP diastolic', 'unit' => 'mmHg', 'min' => 30, 'max' => 160, 'lt' => 'bp_sys', 'required_with' => ['bp_sys'], 'placeholder' => '80'],
            ['key' => 'pulse', 'type' => 'integer', 'label' => 'Pulse', 'unit' => 'bpm', 'min' => 20, 'max' => 250, 'placeholder' => '72'],
            ['key' => 'temperature', 'type' => 'number', 'label' => 'Temperature', 'unit' => '°F', 'min' => 90, 'max' => 110, 'decimals' => 1, 'step' => 0.1, 'placeholder' => '98.6'],
            ['key' => 'spo2', 'type' => 'integer', 'label' => 'SpO2', 'unit' => '%', 'min' => 50, 'max' => 100, 'placeholder' => '98'],
            ['key' => 'resp_rate', 'type' => 'integer', 'label' => 'Respiratory rate', 'unit' => '/min', 'min' => 5, 'max' => 80, 'placeholder' => '16'],
            ['key' => 'weight_kg', 'type' => 'number', 'label' => 'Weight', 'unit' => 'kg', 'min' => 0.5, 'max' => 400, 'decimals' => 1, 'step' => 0.1],
            ['key' => 'height_cm', 'type' => 'number', 'label' => 'Height', 'unit' => 'cm', 'min' => 20, 'max' => 250, 'decimals' => 1, 'step' => 0.1],
            ['key' => 'bmi', 'type' => 'computed', 'computed' => 'bmi', 'from' => ['weight_kg', 'height_cm'], 'label' => 'BMI', 'unit' => 'kg/m²', 'help' => 'Calculated from weight and height'],
            ['key' => 'blood_sugar', 'type' => 'integer', 'label' => 'Blood sugar (optional)', 'unit' => 'mg/dL', 'min' => 20, 'max' => 800, 'required_with' => ['blood_sugar_type']],
            ['key' => 'blood_sugar_type', 'type' => 'select', 'label' => 'Sugar test', 'required_with' => ['blood_sugar'], 'options' => ['random' => 'Random', 'fasting' => 'Fasting', 'post_meal' => 'After meal']],
        ]],
        ['key' => 'complaint_details', 'title' => 'Chief complaint', 'columns' => 2, 'fields' => [
            ['key' => 'complaint', 'type' => 'textarea', 'label' => 'Complaint', 'required' => true, 'maxlength' => 2000, 'quick' => ['Fever', 'Cough', 'Cold', 'Sore throat', 'Headache', 'Body ache', 'Weakness', 'Stomach pain', 'Vomiting', 'Loose motions', 'Breathlessness', 'Chest pain', 'Skin rash', 'Follow-up']],
            ['key' => 'complaint_duration', 'type' => 'text', 'label' => 'Duration', 'maxlength' => 100, 'placeholder' => 'e.g. 3 days'],
            ['key' => 'complaint_severity', 'type' => 'select', 'label' => 'Severity', 'options' => ['mild' => 'Mild', 'moderate' => 'Moderate', 'severe' => 'Severe']],
        ]],
        ['key' => 'assessment', 'title' => 'Examination and diagnosis', 'columns' => 1, 'fields' => [
            ['key' => 'history', 'type' => 'textarea', 'label' => 'History', 'maxlength' => 5000],
            ['key' => 'examination', 'type' => 'textarea', 'label' => 'Examination', 'maxlength' => 5000],
            ['key' => 'diagnosis', 'type' => 'textarea', 'label' => 'Diagnosis', 'required' => true, 'maxlength' => 2000],
        ]],
        ['key' => 'plan', 'title' => 'Advice and plan', 'columns' => 1, 'fields' => [
            ['key' => 'advice', 'type' => 'textarea', 'label' => 'Advice', 'maxlength' => 3000],
            ['key' => 'precautions', 'type' => 'textarea', 'label' => 'Precautions', 'maxlength' => 2000],
            ['key' => 'plan', 'type' => 'textarea', 'label' => 'Plan', 'maxlength' => 3000],
        ]],
        ['key' => 'followup', 'title' => 'Follow-up', 'columns' => 2, 'fields' => [
            ['key' => 'follow_up_date', 'type' => 'date', 'label' => 'Follow-up date', 'min_date' => 'today', 'creates_follow_up' => true, 'help' => 'Creates a follow-up for the patient when this consultation is finalized'],
        ]],
    ],
];
