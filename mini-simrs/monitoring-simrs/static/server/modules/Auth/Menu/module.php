<?php

return [
    'key' => 'auth',
    'name' => 'Pengguna & RBAC',
    'is_system' => true,
    'required_tables' => ['users'],
    'component_keys' => ['users'],
    'icons' => ['Users'],
    'categories' => [
        'sistem' => [
            'label' => 'Sistem & Akses',
            'to' => '#cat-sistem',
            'order_num' => 30,
            'tone' => 'lavender',
            'is_system' => true,
        ],
    ],
    'menus' => [
        [
            'label' => 'Pengguna & RBAC',
            'subtitle' => 'Operator & matriks izin',
            'icon' => 'Users',
            'tone' => 'lavender',
            'to' => '/users',
            'category' => 'sistem',
            'order_num' => 10,
            'component_key' => 'users',
            'roles' => ['superadmin', 'owner', 'admin'],
        ],
    ],
    'permissions' => [
        ['slug' => 'users.view', 'component_key' => 'users', 'description' => 'Lihat pengguna'],
        ['slug' => 'users.manage', 'component_key' => 'users', 'description' => 'Kelola pengguna'],
    ],
];
