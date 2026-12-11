<?php

return [
    'key' => 'dashboard',
    'name' => 'Ringkasan Operasional',
    'required_tables' => [],
    'component_keys' => ['overview'],
    'icons' => ['LayoutDashboard'],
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
            'label' => 'Ringkasan Operasional',
            'subtitle' => 'KPI instalasi & aktivitas',
            'icon' => 'LayoutDashboard',
            'tone' => 'blue',
            'to' => '/overview',
            'category' => 'klien',
            'order_num' => 10,
            'component_key' => 'overview',
            'roles' => ['superadmin', 'owner', 'admin', 'finance', 'marketing', 'software', 'hardware', 'teknisi', 'client'],
        ],
    ],
    'permissions' => [
        ['slug' => 'dashboard.view', 'component_key' => 'overview', 'description' => 'Lihat ringkasan operasional'],
    ],
];
