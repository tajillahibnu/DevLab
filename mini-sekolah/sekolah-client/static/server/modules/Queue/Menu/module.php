<?php

return [
    'key' => 'queue',
    'name' => 'Antrean TU & PPDB',
    'required_tables' => ['queue_channels', 'queues', 'reservations'],
    'component_keys' => ['antrian'],
    'icons' => ['CalendarClock'],
    'categories' => [],
    'menus' => [
        [
            'label' => 'Antrean TU & PPDB',
            'subtitle' => 'Loket layanan, PPDB & janji temu',
            'icon' => 'CalendarClock',
            'tone' => 'yellow',
            'to' => '/antrian',
            'category' => 'akademik',
            'order_num' => 10,
            'component_key' => 'antrian',
            'roles' => ['superadmin', 'kepala_sekolah', 'admin_tu', 'bk', 'bendahara'],
        ],
    ],
    'permissions' => [
        ['slug' => 'queue.manage', 'component_key' => 'antrian', 'description' => 'Kelola antrean TU, PPDB & janji temu wali murid'],
    ],
];
