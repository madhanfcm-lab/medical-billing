<?php

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryPurchase;
use App\Models\InventoryPurchaseReturn;
use App\Models\InventorySupplier;
use App\Models\InventoryTransfer;

return [
    'types' => [
        'inventory_item' => 'Inventory item',
        'inventory_supplier' => 'Supplier',
        'inventory_purchase' => 'Purchase',
        'inventory_purchase_return' => 'Purchase return',
        'inventory_transfer' => 'Stock transfer',
        'inventory_movement' => 'Stock movement',
    ],
    'morph' => [
        'inventory_item' => InventoryItem::class,
        'inventory_supplier' => InventorySupplier::class,
        'inventory_purchase' => InventoryPurchase::class,
        'inventory_purchase_return' => InventoryPurchaseReturn::class,
        'inventory_transfer' => InventoryTransfer::class,
        'inventory_movement' => InventoryMovement::class,
    ],
];
