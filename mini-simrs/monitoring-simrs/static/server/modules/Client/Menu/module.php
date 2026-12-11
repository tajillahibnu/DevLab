<?php

return [
    'key' => 'client',
    'name' => 'Klinik, RS & Instalasi',
    'required_tables' => ['organizations', 'installations'],
    'component_keys' => ['clients'],
    'icons' => ['Building2'],
    'categories' => [
        'klien' => [
            'label' => 'Ringkasan & Klien',
            'to' => '#cat-klien',
            'order_num' => 10,
            'tone' => 'blue',
        ],
    ],
    'menus' => [
        [
            'label' => 'Klinik, RS & Instalasi',
            'subtitle' => 'Organisasi & server klien',
            'icon' => 'Building2',
            'tone' => 'mint',
            'to' => '/clients',
            'category' => 'klien',
            'order_num' => 20,
            'component_key' => 'clients',
            'roles' => ['superadmin', 'owner', 'admin', 'finance', 'marketing', 'software', 'hardware', 'teknisi', 'client'],
        ],
    ],
    'permissions' => [
        ['slug' => 'organizations.view', 'component_key' => 'clients', 'description' => 'Lihat organisasi'],
        ['slug' => 'organizations.manage', 'component_key' => 'clients', 'description' => 'Kelola organisasi'],
        ['slug' => 'installations.view', 'component_key' => 'clients', 'description' => 'Lihat instalasi'],
        ['slug' => 'installations.manage', 'component_key' => 'clients', 'description' => 'Kelola instalasi'],
        ['slug' => 'installations.hardware', 'component_key' => 'clients', 'description' => 'Kelola catatan hardware instalasi'],
    ],
];
