<?php

return [
    'key' => 'billing',
    'name' => 'Paket & Order Komersial',
    'required_tables' => ['packages', 'orders', 'balance_ledgers'],
    'component_keys' => ['orders'],
    'icons' => ['CreditCard'],
    'categories' => [],
    'menus' => [
        [
            'label' => 'Paket & Order',
            'subtitle' => 'Katalog paket & verifikasi bayar',
            'icon' => 'CreditCard',
            'tone' => 'peach',
            'to' => '/orders',
            'category' => 'operasional',
            'order_num' => 30,
            'component_key' => 'orders',
            'roles' => ['superadmin', 'owner', 'admin', 'finance', 'marketing', 'software', 'teknisi', 'client'],
        ],
    ],
    'permissions' => [
        ['slug' => 'packages.view', 'component_key' => 'orders', 'description' => 'Melihat master paket lisensi dan saldo'],
        ['slug' => 'packages.manage', 'component_key' => 'orders', 'description' => 'Mengelola master paket lisensi dan saldo'],
        ['slug' => 'orders.view', 'component_key' => 'orders', 'description' => 'Melihat daftar order dan status pembayaran'],
        ['slug' => 'orders.create', 'component_key' => 'orders', 'description' => 'Membuat order paket untuk sekolah klien'],
        ['slug' => 'orders.verify', 'component_key' => 'orders', 'description' => 'Memverifikasi atau menolak pembayaran order'],
        ['slug' => 'ledgers.view', 'component_key' => 'orders', 'description' => 'Melihat riwayat saldo & catatan penanganan saldo sisa'],
    ],
];
