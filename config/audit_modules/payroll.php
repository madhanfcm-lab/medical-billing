<?php

use App\Models\PayrollEntry;
use App\Models\PayrollRun;
use App\Models\PayrollStructure;

return [
    'types' => [
        'payroll_structure' => 'Salary structure',
        'payroll_run' => 'Payroll run',
        'payroll_entry' => 'Payroll entry',
    ],
    'morph' => [
        'payroll_structure' => PayrollStructure::class,
        'payroll_run' => PayrollRun::class,
        'payroll_entry' => PayrollEntry::class,
    ],
];
