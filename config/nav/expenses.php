<?php

return [
    ['title' => 'Finance', 'items' => [
        ['Expenses', 'bi-receipt-cutoff', 'expenses.index', 'expenses.index|expenses.create|expenses.show|expenses.edit', 'expenses.view'],
        ['Recurring expenses', 'bi-arrow-repeat', 'expenses.recurring.index', 'expenses.recurring.*', 'expenses.manage'],
        ['Expense categories', 'bi-tags', 'expenses.categories.index', 'expenses.categories.*', 'expenses.manage'],
        ['Profit & Loss', 'bi-graph-up-arrow', 'expenses.pnl', 'expenses.pnl*', 'finance.pnl'],
    ]],
];
