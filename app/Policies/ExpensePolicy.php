<?php

namespace App\Policies;

use App\Enums\ExpenseStatus;
use App\Enums\Role;
use App\Models\Expense;
use App\Models\User;

/** Record-level rules of the expense workflow. Branch and clinic isolation come from the model scopes (route binding). */
class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('expenses.view');
    }

    public function view(User $user, Expense $expense): bool
    {
        return $user->can('expenses.view');
    }

    public function create(User $user): bool
    {
        return $user->can('expenses.manage');
    }

    /** Only draft and rejected entries can be changed or removed. */
    public function update(User $user, Expense $expense): bool
    {
        return $user->can('expenses.manage') && $expense->status->isEditable();
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $this->update($user, $expense);
    }

    public function submit(User $user, Expense $expense): bool
    {
        return $this->update($user, $expense);
    }

    /** Four-eyes rule: you cannot approve what you submitted yourself, except the clinic admin (a one-person clinic still needs to approve). */
    public function approve(User $user, Expense $expense): bool
    {
        return $user->can('expenses.approve') && $expense->status === ExpenseStatus::Submitted
            && ($expense->submitted_by !== $user->id || $user->hasRole(Role::Admin->value));
    }

    public function reject(User $user, Expense $expense): bool
    {
        return $this->approve($user, $expense);
    }

    public function reverse(User $user, Expense $expense): bool
    {
        return $user->can('expenses.approve') && $expense->status === ExpenseStatus::Approved;
    }

    /** Can the user approve their own new entry in one step ("Save and approve")? Same rule as approve(), for an entry they are about to submit. */
    public function approveOwn(User $user): bool
    {
        return $user->can('expenses.approve') && $user->hasRole(Role::Admin->value);
    }
}
