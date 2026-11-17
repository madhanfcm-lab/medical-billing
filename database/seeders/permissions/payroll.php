<?php

// payroll.view: see structures, runs and every payslip. payroll.manage: edit structures, generate/review runs.
// payroll.approve: approve and reverse payroll. payroll.pay: record the payment. payroll.self: read only your own approved payslips.
return [
    'permissions' => ['payroll.view', 'payroll.manage', 'payroll.approve', 'payroll.pay', 'payroll.self'],
    'roles' => [
        'receptionist' => ['payroll.self'],
        'doctor' => ['payroll.self'],
    ],
];
