<?php

return [
    'key' => 'dashboard',
    'name' => 'Dashboard Monitoring Sekolah',
    'required_tables' => [],
    'component_keys' => ['overview'],
    'icons' => ['LayoutDashboard'],
    'categories' => [
        'operasional' => [
            'label' => 'Operasional',
            'to' => '#cat-operasional',
            'order_num' => 10,
            'tone' => 'blue',
        ],
    ],
    'menus' => [
        [
            'label' => 'Ringkasan',
            'subtitle' => 'KPI sekolah & aktivitas terbaru',
            'icon' => 'LayoutDashboard',
            'tone' => 'blue',
            'to' => '/overview',
            'category' => 'operasional',
            'order_num' => 10,
            'component_key' => 'overview',
            'roles' => ['superadmin', 'owner', 'admin', 'finance', 'marketing', 'software', 'hardware', 'teknisi', 'client'],
        ],
    ],
    'permissions' => [
        ['slug' => 'dashboard.view', 'component_key' => 'overview', 'description' => 'Melihat ringkasan dashboard monitoring sekolah'],
    ],
];
