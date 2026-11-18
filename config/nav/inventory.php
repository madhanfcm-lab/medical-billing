<?php

return [
    ['title' => 'Inventory', 'items' => [
        ['Stock overview', 'bi-boxes', 'inventory.index', 'inventory.index', 'inventory.view'],
        ['Items', 'bi-box-seam', 'inventory.items.index', 'inventory.items.*', 'inventory.view'],
        ['Stock alerts', 'bi-exclamation-triangle', 'inventory.alerts', 'inventory.alerts', 'inventory.view'],
        ['Record usage', 'bi-dash-circle', 'inventory.usage.create', 'inventory.usage.*', 'inventory.manage'],
        ['Adjust stock', 'bi-sliders', 'inventory.adjustments.create', 'inventory.adjustments.*', 'inventory.adjust'],
        ['Purchases', 'bi-cart-check', 'inventory.purchases.index', 'inventory.purchases.*', 'inventory.view'],
        ['Purchase returns', 'bi-box-arrow-up', 'inventory.returns.index', 'inventory.returns.*', 'inventory.view'],
        ['Transfers', 'bi-arrow-left-right', 'inventory.transfers.index', 'inventory.transfers.*', 'inventory.view'],
        ['Movements', 'bi-journal-text', 'inventory.movements.index', 'inventory.movements.*', 'inventory.view'],
        ['Valuation', 'bi-currency-rupee', 'inventory.valuation', 'inventory.valuation', 'inventory.view'],
        ['Suppliers', 'bi-truck', 'inventory.suppliers.index', 'inventory.suppliers.*', 'suppliers.manage'],
        ['Categories', 'bi-tags', 'inventory.categories.index', 'inventory.categories.*', 'inventory.manage'],
        ['Stock settings', 'bi-gear', 'inventory.settings.edit', 'inventory.settings.*', 'inventory.adjust'],
    ]],
];
