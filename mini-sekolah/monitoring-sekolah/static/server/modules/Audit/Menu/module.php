<?php

return [
    'key' => 'audit',
    'name' => 'Audit Log Sistem',
    'required_tables' => ['audit_logs'],
    'component_keys' => ['audit-logs'],
    'icons' => ['ScrollText'],
    'categories' => [],
    'menus' => [
        [
            'label' => 'Log Audit',
            'subtitle' => 'Jejak aktivitas & perubahan data',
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
        ['slug' => 'audit_logs.view', 'component_key' => 'audit-logs', 'description' => 'Melihat jejak audit aktivitas sistem'],
    ],
];
