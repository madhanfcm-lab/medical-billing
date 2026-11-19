<?php

/*
| Attendance rules used to prorate a month's salary (see docs/phase-8-payroll.md).
| The salary month is always its calendar days. Days before the joining date are not payable.
*/
return [
    // Leave (attendance status "leave") is paid by default. Set false to treat leave like an absence.
    'leave_is_paid' => (bool) env('PAYROLL_LEAVE_IS_PAID', true),

    // Days with no attendance record: true = paid (only recorded absences reduce pay), false = unpaid.
    'unmarked_days_paid' => (bool) env('PAYROLL_UNMARKED_DAYS_PAID', true),
];
