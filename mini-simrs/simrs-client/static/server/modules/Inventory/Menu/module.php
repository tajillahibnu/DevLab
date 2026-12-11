<?php

return [
    'key' => 'inventory',
    'name' => 'Inventaris & Batch',
    'required_tables' => ['items', 'item_batches'],
    'component_keys' => ['inventaris'],
    'icons' => ['Package'],
    'categories' => [
        'farmasi' => [
            'label' => 'Farmasi & Logistik',
            'to' => '#cat-farmasi',
            'order_num' => 20,
            'tone' => 'mint',
        ],
    ],
    'menus' => [
        [
            'label' => 'Inventaris & Batch',
            'subtitle' => 'Stok obat, batch & kedaluwarsa',
            'icon' => 'Package',
            'tone' => 'mint',
            'to' => '/inventaris',
            'category' => 'farmasi',
            'order_num' => 20,
            'component_key' => 'inventaris',
            'roles' => ['superadmin', 'admin_rs', 'farmasi', 'gudang'],
        ],
    ],
    'permissions' => [
        ['slug' => 'inventory.manage', 'component_key' => 'inventaris', 'description' => 'Kelola master & stok barang'],
    ],
];
