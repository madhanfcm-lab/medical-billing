<?php

use App\Reports\InventoryExpiryReport;
use App\Reports\InventoryLowStockReport;
use App\Reports\InventoryMovementReport;
use App\Reports\InventoryPurchaseReport;
use App\Reports\InventoryReconciliationReport;
use App\Reports\InventoryStockReport;

return [
    InventoryStockReport::class,
    InventoryLowStockReport::class,
    InventoryExpiryReport::class,
    InventoryMovementReport::class,
    InventoryPurchaseReport::class,
    InventoryReconciliationReport::class,
];
