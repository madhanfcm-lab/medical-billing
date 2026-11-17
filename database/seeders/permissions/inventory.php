<?php

// Inventory: view stock; manage items, categories, purchases, usage and transfers; adjust (write off / correct) stock and change stock settings; manage suppliers.
return [
    'permissions' => ['inventory.view', 'inventory.manage', 'inventory.adjust', 'suppliers.manage'],
    'roles' => [
        'receptionist' => ['inventory.view', 'inventory.manage'],
        'doctor' => ['inventory.view'],
    ],
];
