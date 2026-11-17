<?php

use App\Models\DentalAttachment;
use App\Models\DentalFinding;
use App\Models\DentalPlan;
use App\Models\DentalPlanItem;

return [
    'types' => [
        'dental_plan' => 'Dental plan',
        'dental_plan_item' => 'Dental procedure',
        'dental_finding' => 'Dental finding',
        'dental_attachment' => 'Dental file',
    ],
    'morph' => [
        'dental_plan' => DentalPlan::class,
        'dental_plan_item' => DentalPlanItem::class,
        'dental_finding' => DentalFinding::class,
        'dental_attachment' => DentalAttachment::class,
    ],
];
