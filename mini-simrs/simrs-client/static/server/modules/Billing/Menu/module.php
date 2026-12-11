<?php

return [
    'key' => 'billing',
    'name' => 'Billing & Asuransi',
    'required_tables' => ['invoices'],
    'component_keys' => ['billing'],
    'icons' => ['CreditCard'],
    'categories' => [
        'operasional' => [
            'label' => 'Operasional & Keuangan',
            'to' => '#cat-operasional',
            'order_num' => 30,
            'tone' => 'peach',
        ],
    ],
    'menus' => [
        [
            'label' => 'Billing & Asuransi',
            'subtitle' => 'Tagihan, pembayaran & klaim',
            'icon' => 'CreditCard',
            'tone' => 'peach',
            'to' => '/billing',
            'category' => 'operasional',
            'order_num' => 10,
            'component_key' => 'billing',
            'roles' => ['superadmin', 'admin_rs', 'kasir'],
        ],
    ],
    'permissions' => [
        ['slug' => 'billing.manage', 'component_key' => 'billing', 'description' => 'Kelola tagihan & pembayaran'],
    ],
];
