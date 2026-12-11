<?php

return [
    'key' => 'his',
    'name' => 'Pelayanan Klinis (HIS)',
    'required_tables' => ['patients', 'encounters'],
    'component_keys' => ['rawat-jalan', 'layanan'],
    'icons' => ['Stethoscope', 'Activity'],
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
            'label' => 'Rawat Jalan & SOAP',
            'subtitle' => 'Asesmen awal & pemeriksaan dokter',
            'icon' => 'Stethoscope',
            'tone' => 'blue',
            'to' => '/rawat-jalan',
            'category' => 'klinis',
            'order_num' => 20,
            'component_key' => 'rawat-jalan',
            'roles' => ['superadmin', 'admin_rs', 'pendaftaran', 'perawat', 'dokter', 'farmasi', 'kasir', 'hrd'],
        ],
        [
            'label' => 'Master Layanan',
            'subtitle' => 'Tindakan & penunjang medis',
            'icon' => 'Activity',
            'tone' => 'peach',
            'to' => '/layanan',
            'category' => 'klinis',
            'order_num' => 30,
            'component_key' => 'layanan',
            'roles' => ['superadmin', 'admin_rs', 'dokter', 'perawat'],
        ],
    ],
    'permissions' => [
        ['slug' => 'patients.manage', 'component_key' => 'rawat-jalan', 'description' => 'Registrasi & kelola pasien'],
        ['slug' => 'rajal.view', 'component_key' => 'rawat-jalan', 'description' => 'Lihat kunjungan rawat jalan'],
        ['slug' => 'rajal.soap', 'component_key' => 'rawat-jalan', 'description' => 'Isi & finalisasi SOAP'],
    ],
];
