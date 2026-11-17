<?php

use App\Reports\BranchRevenueReport;
use App\Reports\PaymentMethodReport;
use App\Reports\PaymentReport;

// The analytics reports that did not exist before Phase 3. The rest of the financial set already lives in
// ReportRegistry: Daily Collection (collection), Invoices, Outstanding Dues, EMI Plans, Doctor-wise Revenue.
return [
    PaymentReport::class,
    BranchRevenueReport::class,
    PaymentMethodReport::class,
];
