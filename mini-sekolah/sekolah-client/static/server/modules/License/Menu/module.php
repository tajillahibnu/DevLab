<?php

return [
    'key' => 'license',
    'name' => 'Lisensi & Print Gate',
    'required_tables' => ['installation_settings', 'local_usage_ledgers', 'sync_outbox'],
    'component_keys' => ['lisensi'],
    'icons' => ['KeyRound'],
    'categories' => [],
    'menus' => [
        [
            'label' => 'Lisensi & Print Gate',
            'subtitle' => 'Aktivasi ES256 & status cetak',
            'icon' => 'KeyRound',
            'tone' => 'yellow',
            'to' => '/lisensi',
            'category' => 'sistem',
            'order_num' => 10,
            'component_key' => 'lisensi',
            'roles' => ['superadmin', 'kepala_sekolah', 'admin_tu'],
        ],
    ],
    'permissions' => [
        ['slug' => 'license.manage', 'component_key' => 'lisensi', 'description' => 'Kelola aktivasi ES256 & konfigurasi instalasi sekolah'],
        ['slug' => 'print.execute', 'component_key' => 'lisensi', 'description' => 'Cetak dokumen resmi melalui Print Gate'],
    ],
];
