<?php

return [
    'key' => 'license',
    'name' => 'Aktivasi & Lisensi',
    'required_tables' => ['installation_settings'],
    'component_keys' => ['lisensi'],
    'icons' => ['KeyRound'],
    'categories' => [
        'sistem' => [
            'label' => 'Sistem & Akses',
            'to' => '#cat-sistem',
            'order_num' => 40,
            'tone' => 'lavender',
            'is_system' => true,
        ],
    ],
    'menus' => [
        [
            'label' => 'Aktivasi & Lisensi',
            'subtitle' => 'Lisensi & status Print Gate',
            'icon' => 'KeyRound',
            'tone' => 'pink',
            'to' => '/lisensi',
            'category' => 'sistem',
            'order_num' => 10,
            'component_key' => 'lisensi',
            'roles' => ['superadmin', 'admin_rs'],
        ],
    ],
    'permissions' => [
        ['slug' => 'license.manage', 'component_key' => 'lisensi', 'description' => 'Kelola aktivasi & lisensi'],
        ['slug' => 'print.execute', 'component_key' => 'lisensi', 'description' => 'Cetak dokumen melalui Print Gate'],
    ],
];
