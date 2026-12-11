<?php

return [
    'key' => 'pharmacy',
    'name' => 'Farmasi & Telaah',
    'required_tables' => ['prescriptions'],
    'component_keys' => ['farmasi'],
    'icons' => ['Pill'],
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
            'label' => 'Farmasi & Telaah',
            'subtitle' => 'Resep, racikan & penyerahan obat',
            'icon' => 'Pill',
            'tone' => 'mint',
            'to' => '/farmasi',
            'category' => 'farmasi',
            'order_num' => 10,
            'component_key' => 'farmasi',
            'roles' => ['superadmin', 'admin_rs', 'dokter', 'farmasi'],
        ],
    ],
    'permissions' => [
        ['slug' => 'pharmacy.dispense', 'component_key' => 'farmasi', 'description' => 'Penyerahan resep farmasi'],
    ],
];
