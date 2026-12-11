<?php

return [
    'key' => 'hris',
    'name' => 'HRIS & Penjadwalan',
    'required_tables' => ['units', 'staff_profiles'],
    'component_keys' => ['hris'],
    'icons' => ['Users'],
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
            'label' => 'HRIS & Penjadwalan',
            'subtitle' => 'Unit, pegawai, jadwal & akun',
            'icon' => 'Users',
            'tone' => 'lavender',
            'to' => '/hris',
            'category' => 'operasional',
            'order_num' => 20,
            'component_key' => 'hris',
            'roles' => ['superadmin', 'admin_rs', 'hrd'],
        ],
    ],
    'permissions' => [
        ['slug' => 'hris.manage', 'component_key' => 'hris', 'description' => 'Kelola pegawai, jadwal & unit'],
    ],
];
