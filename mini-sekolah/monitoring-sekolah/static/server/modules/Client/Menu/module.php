<?php

return [
    'key' => 'client',
    'name' => 'Sekolah & Instalasi Server',
    'required_tables' => ['organizations', 'installations'],
    'component_keys' => ['clients'],
    'icons' => ['School'],
    'categories' => [],
    'menus' => [
        [
            'label' => 'Sekolah & Instalasi',
            'subtitle' => 'Yayasan, sekolah & server lokal',
            'icon' => 'School',
            'tone' => 'mint',
            'to' => '/clients',
            'category' => 'operasional',
            'order_num' => 20,
            'component_key' => 'clients',
            'roles' => ['superadmin', 'owner', 'admin', 'finance', 'marketing', 'software', 'hardware', 'teknisi', 'client'],
        ],
    ],
    'permissions' => [
        ['slug' => 'organizations.view', 'component_key' => 'clients', 'description' => 'Melihat data sekolah dan yayasan'],
        ['slug' => 'organizations.manage', 'component_key' => 'clients', 'description' => 'Membuat dan mengubah data sekolah dan yayasan'],
        ['slug' => 'installations.view', 'component_key' => 'clients', 'description' => 'Melihat instalasi server Sekolah Client'],
        ['slug' => 'installations.manage', 'component_key' => 'clients', 'description' => 'Mengelola instalasi, token API, dan status klien'],
        ['slug' => 'installations.hardware', 'component_key' => 'clients', 'description' => 'Mengelola catatan kesiapan perangkat keras sekolah'],
    ],
];
