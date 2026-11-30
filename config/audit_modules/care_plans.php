<?php

use App\Models\CarePlan;
use App\Models\CarePlanItem;

return [
    'types' => ['care_plan' => 'Care plan', 'care_plan_item' => 'Care plan procedure'],
    'morph' => ['care_plan' => CarePlan::class, 'care_plan_item' => CarePlanItem::class],
];
