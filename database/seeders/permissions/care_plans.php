<?php

// Care plans (treatment / procedure plans with an estimate): doctors write them, reception bills them. Billing is a separate permission.
return [
    'permissions' => ['care_plans.view', 'care_plans.manage', 'care_plans.bill'],
    'roles' => [
        'doctor' => ['care_plans.view', 'care_plans.manage'],
        'receptionist' => ['care_plans.view', 'care_plans.bill'],
    ],
];
