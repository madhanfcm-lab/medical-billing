<?php

// Phase 6. Admin gets all. Other roles get none by default: expenses and profit are owner-level financial data.
return [
    'permissions' => ['expenses.view', 'expenses.manage', 'expenses.approve', 'finance.pnl'],
    'roles' => [],
];
