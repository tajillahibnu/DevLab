<?php

return [
    'key' => 'inventory',
    'name' => 'Sarpras & Perpustakaan',
    'required_tables' => ['items', 'item_batches', 'stock_movements'],
    'component_keys' => ['inventaris'],
    'icons' => ['Package'],
    'categories' => [],
    'menus' => [
        [
            'label' => 'Sarpras & Perpustakaan',
            'subtitle' => 'Aset sekolah, buku & sirkulasi pinjam',
            'icon' => 'Package',
            'tone' => 'mint',
            'to' => '/inventaris',
            'category' => 'sdm',
            'order_num' => 20,
            'component_key' => 'inventaris',
            'roles' => ['superadmin', 'kepala_sekolah', 'pustakawan_sarpras', 'admin_tu'],
        ],
    ],
    'permissions' => [
        ['slug' => 'inventory.manage', 'component_key' => 'inventaris', 'description' => 'Kelola aset sarpras, buku perpus & peminjaman'],
    ],
];
