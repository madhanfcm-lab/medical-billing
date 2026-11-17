<?php

// Dental treatment management. Admin gets everything; doctors manage the dental records of their own patients;
// the front desk can look (chart, plans, prices) but cannot change clinical records or open X-rays / photos / consents.
return [
    'permissions' => ['dental.view', 'dental.manage', 'dental.files'],
    'roles' => [
        'receptionist' => ['dental.view'],
        'doctor' => ['dental.view', 'dental.manage', 'dental.files'],
    ],
];
