<?php

use App\Reports\ExpenseBranchReport;
use App\Reports\ExpenseCategoryReport;
use App\Reports\ExpensePeriodReport;
use App\Reports\ExpenseRegisterReport;
use App\Reports\ExpenseVsCollectionReport;
use App\Reports\ProfitLossReport;

return [ExpenseRegisterReport::class, ExpenseCategoryReport::class, ExpensePeriodReport::class, ExpenseBranchReport::class, ExpenseVsCollectionReport::class, ProfitLossReport::class];
