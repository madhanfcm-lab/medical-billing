<?php

use App\Models\PatientClinicalNote;
use App\Models\PatientCondition;
use App\Models\PatientDocument;
use App\Models\PatientMedicalProfile;
use App\Models\PatientMedication;
use App\Models\PatientPrescription;

return [
    'types' => [
        'records_profile' => 'Medical history',
        'records_condition' => 'Medical condition',
        'records_medication' => 'Medication',
        'records_note' => 'Clinical note',
        'records_prescription' => 'Prescription',
        'records_document' => 'Medical document',
    ],
    'morph' => [
        'records_profile' => PatientMedicalProfile::class,
        'records_condition' => PatientCondition::class,
        'records_medication' => PatientMedication::class,
        'records_note' => PatientClinicalNote::class,
        'records_prescription' => PatientPrescription::class,
        'records_document' => PatientDocument::class,
    ],
];
