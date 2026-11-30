<?php

/*
| Measurements shown as a history ("Trends") on a patient's medical record. A metric is read from the values already written in consultations, wherever
| a consultation form has the field, so the numbers are entered once and never copied. A metric only appears for a patient who has at least one value.
| Each specialty module adds its own metrics here. No normal ranges and no "abnormal" flags are shown: the doctor reads the numbers.
|   keys   = the consultation field key(s) holding the value(s); two keys are plotted as two lines (e.g. blood pressure)
|   labels = the name of each line, in the same order
*/
return [
    'metrics' => [
        'bp' => ['label' => 'Blood pressure', 'unit' => 'mmHg', 'keys' => ['bp_sys', 'bp_dia'], 'labels' => ['Systolic', 'Diastolic']],
        'pulse' => ['label' => 'Pulse', 'unit' => 'bpm', 'keys' => ['pulse'], 'labels' => ['Pulse']],
        'temperature' => ['label' => 'Temperature', 'unit' => '°F', 'keys' => ['temperature'], 'labels' => ['Temperature']],
        'spo2' => ['label' => 'Oxygen saturation (SpO2)', 'unit' => '%', 'keys' => ['spo2'], 'labels' => ['SpO2']],
        'resp_rate' => ['label' => 'Respiratory rate', 'unit' => '/min', 'keys' => ['resp_rate'], 'labels' => ['Rate']],
        'weight' => ['label' => 'Weight', 'unit' => 'kg', 'keys' => ['weight_kg'], 'labels' => ['Weight']],
        'height' => ['label' => 'Height', 'unit' => 'cm', 'keys' => ['height_cm'], 'labels' => ['Height']],
        'bmi' => ['label' => 'BMI', 'unit' => '', 'keys' => ['bmi'], 'labels' => ['BMI']],
        'blood_sugar' => ['label' => 'Blood sugar', 'unit' => 'mg/dL', 'keys' => ['blood_sugar'], 'labels' => ['Sugar'], 'note_key' => 'blood_sugar_type'],
    ],
];
