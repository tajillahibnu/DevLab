<?php

return [
    'key' => 'queue',
    'name' => 'Antrian & Reservasi',
    'required_tables' => ['queues', 'queue_channels'],
    'component_keys' => ['antrian'],
    'icons' => ['CalendarClock'],
    'categories' => [
        'klinis' => [
            'label' => 'Pelayanan Klinis',
            'to' => '#cat-klinis',
            'order_num' => 10,
            'tone' => 'blue',
        ],
    ],
    'menus' => [
        [
            'label' => 'Antrian & Reservasi',
            'subtitle' => 'Antrean multi-layanan & kiosk',
            'icon' => 'CalendarClock',
            'tone' => 'yellow',
            'to' => '/antrian',
            'category' => 'klinis',
            'order_num' => 10,
            'component_key' => 'antrian',
            'roles' => ['superadmin', 'admin_rs', 'pendaftaran', 'perawat'],
        ],
    ],
    'permissions' => [
        ['slug' => 'queue.manage', 'component_key' => 'antrian', 'description' => 'Kelola antrian & panggil pasien'],
    ],
];
