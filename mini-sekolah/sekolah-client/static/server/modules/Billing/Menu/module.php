<?php

return [
    'key' => 'billing',
    'name' => 'Keuangan & SPP Sekolah',
    'required_tables' => ['funding_sources', 'invoices', 'invoice_items'],
    'component_keys' => ['billing'],
    'icons' => ['CreditCard'],
    'categories' => [],
    'menus' => [
        [
            'label' => 'Keuangan & SPP',
            'subtitle' => 'Tagihan SPP, cicilan & BOS/Beasiswa',
            'icon' => 'CreditCard',
            'tone' => 'peach',
            'to' => '/billing',
            'category' => 'sdm',
            'order_num' => 30,
            'component_key' => 'billing',
            'roles' => ['superadmin', 'kepala_sekolah', 'bendahara', 'admin_tu'],
        ],
    ],
    'permissions' => [
        ['slug' => 'billing.manage', 'component_key' => 'billing', 'description' => 'Kelola tagihan SPP, pembayaran & sumber dana BOS/Beasiswa'],
    ],
];
