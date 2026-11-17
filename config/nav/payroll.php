<?php

return [
    ['title' => 'Team', 'items' => [
        ['Payroll', 'bi-cash-stack', 'payroll.index', 'payroll.index|payroll.runs.*|payroll.entries.*|payroll.payslips.*', 'payroll.view'],
        ['Salary structures', 'bi-sliders', 'payroll.structures.index', 'payroll.structures.*', 'payroll.view'],
        ['My payslips', 'bi-file-earmark-text', 'payroll.my', 'payroll.my', 'payroll.self'],
    ]],
];
