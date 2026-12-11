<?php

return [
    'key' => 'template',
    'name' => 'Template RBAC & Menu',
    'is_system' => true,
    'required_tables' => ['roles', 'menus', 'permissions'],
    'component_keys' => ['management'],
    'icons' => ['ShieldCheck'],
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
            'label' => 'Manajemen Menu & Role',
            'subtitle' => 'Direktori menu, role & multi-role',
            'icon' => 'ShieldCheck',
            'tone' => 'lavender',
            'to' => '/manajemen-akses',
            'category' => 'sistem',
            'order_num' => 30,
            'component_key' => 'management',
            'roles' => ['superadmin'],
        ],
    ],
    'permissions' => [
        ['slug' => 'rbac.manage', 'component_key' => 'management', 'description' => 'Kelola role, menu dinamis & hak akses'],
    ],
];
