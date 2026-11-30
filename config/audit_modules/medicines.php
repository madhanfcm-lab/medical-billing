<?php

use App\Models\Medicine;
use App\Models\PrescriptionTemplate;

return [
    'types' => ['medicine' => 'Medicine', 'prescription_template' => 'Prescription template'],
    'morph' => ['medicine' => Medicine::class, 'prescription_template' => PrescriptionTemplate::class],
];
