<?php

return [
    'key' => 'billing',
    'name' => 'Paket & Verifikasi Order',
    'required_tables' => ['packages', 'orders'],
    'component_keys' => ['orders'],
    'icons' => ['ShoppingBag'],
    'categories' => [
        'komersial' => [
            'label' => 'Komersial & Lisensi',
            'to' => '#cat-komersial',
            'order_num' => 20,
            'tone' => 'mint',
        ],
    ],
    'menus' => [
        [
            'label' => 'Paket & Verifikasi Order',
            'subtitle' => 'Order & pembayaran klien',
            'icon' => 'ShoppingBag',
            'tone' => 'yellow',
            'to' => '/orders',
            'category' => 'komersial',
            'order_num' => 10,
            'component_key' => 'orders',
            'roles' => ['superadmin', 'owner', 'admin', 'finance', 'marketing', 'software', 'teknisi', 'client'],
        ],
    ],
    'permissions' => [
        ['slug' => 'packages.view', 'component_key' => 'orders', 'description' => 'Lihat paket'],
        ['slug' => 'packages.manage', 'component_key' => 'orders', 'description' => 'Kelola paket'],
        ['slug' => 'orders.view', 'component_key' => 'orders', 'description' => 'Lihat order'],
        ['slug' => 'orders.create', 'component_key' => 'orders', 'description' => 'Buat order'],
        ['slug' => 'orders.verify', 'component_key' => 'orders', 'description' => 'Verifikasi order'],
    ],
];
