<?php

return [
    'key' => 'audit',
    'name' => 'Audit Log Sistem',
    'required_tables' => ['audit_logs'],
    'component_keys' => ['audit-logs'],
    'icons' => ['ScrollText'],
    'categories' => [
        'sistem' => [
            'label' => 'Sistem & Akses',
            'to' => '#cat-sistem',
            'order_num' => 30,
            'tone' => 'lavender',
        ],
    ],
    'menus' => [
        [
            'label' => 'Audit Log Sistem',
            'subtitle' => 'Jejak aktivitas operator',
            'icon' => 'ScrollText',
            'tone' => 'pink',
            'to' => '/audit-logs',
            'category' => 'sistem',
            'order_num' => 20,
            'component_key' => 'audit-logs',
            'roles' => ['superadmin', 'owner', 'admin', 'finance', 'software'],
        ],
    ],
    'permissions' => [
        ['slug' => 'audit_logs.view', 'component_key' => 'audit-logs', 'description' => 'Lihat audit log sistem'],
    ],
];
