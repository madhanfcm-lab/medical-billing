<?php

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseRecurring;

return [
    'types' => ['expense' => 'Expense', 'expense_category' => 'Expense category', 'expense_recurring' => 'Recurring expense'],
    'morph' => ['expense' => Expense::class, 'expense_category' => ExpenseCategory::class, 'expense_recurring' => ExpenseRecurring::class],
];
