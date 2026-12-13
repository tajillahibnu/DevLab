<?php

return [
    'key' => 'hris',
    'name' => 'HRIS Guru & Tendik',
    'required_tables' => ['units', 'rooms', 'staff_profiles'],
    'component_keys' => ['hris'],
    'icons' => ['Users'],
    'categories' => [
        'sdm' => [
            'label' => 'Kepegawaian & Sarana',
            'to' => '#cat-sdm',
            'order_num' => 25,
            'tone' => 'lavender',
        ],
    ],
    'menus' => [
        [
            'label' => 'HRIS Guru & Jadwal',
            'subtitle' => 'Guru, tendik, ruang kelas & jadwal mengajar',
            'icon' => 'Users',
            'tone' => 'lavender',
            'to' => '/hris',
            'category' => 'sdm',
            'order_num' => 10,
            'component_key' => 'hris',
            'roles' => ['superadmin', 'kepala_sekolah', 'hrd', 'admin_tu'],
        ],
    ],
    'permissions' => [
        ['slug' => 'hris.manage', 'component_key' => 'hris', 'description' => 'Kelola guru, tendik, ruangan & jadwal mengajar'],
    ],
];
