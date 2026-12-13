<?php

return [
    'key' => 'auth',
    'name' => 'Manajemen Pengguna',
    'required_tables' => ['users'],
    'component_keys' => ['users'],
    'icons' => ['Users'],
    'categories' => [],
    'menus' => [
        [
            'label' => 'Pengguna & Peran',
            'subtitle' => 'Akun internal & akun sekolah',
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
        ['slug' => 'users.view', 'component_key' => 'users', 'description' => 'Melihat daftar pengguna & peran'],
        ['slug' => 'users.manage', 'component_key' => 'users', 'description' => 'Membuat dan mengubah pengguna & peran'],
    ],
];
