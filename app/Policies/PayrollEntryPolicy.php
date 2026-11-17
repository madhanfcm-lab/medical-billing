<?php

namespace App\Policies;

use App\Enums\PayrollStatus;
use App\Models\PayrollEntry;
use App\Models\User;

/**
 * Who may open a payslip. payroll.view sees everyone's (any state). Anyone else needs payroll.self AND to be the
 * employee the payslip is for (employee linked to their login), and only once the payroll is approved or paid.
 * Branch and organization scoping is applied before this runs (route binding uses the global scopes).
 */
class PayrollEntryPolicy
{
    public function view(User $user, PayrollEntry $entry): bool
    {
        if ($user->can('payroll.view')) {
            return true;
        }

        return $user->can('payroll.self')
            && in_array($entry->status, [PayrollStatus::Approved, PayrollStatus::Paid], true)
            && $entry->employee?->user_id !== null
            && $entry->employee->user_id === $user->id;
    }
}
