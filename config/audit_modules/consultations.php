<?php

use App\Models\TherapyPlan;
use App\Models\TherapySession;
use App\Models\VisitConsultation;

return [
    'types' => [
        'consultation' => 'Consultation',
        'therapy_plan' => 'Therapy plan',
        'therapy_session' => 'Therapy session',
    ],
    'morph' => [
        'consultation' => VisitConsultation::class,
        'therapy_plan' => TherapyPlan::class,
        'therapy_session' => TherapySession::class,
    ],
];
