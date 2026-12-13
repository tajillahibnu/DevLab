<?php

return [
    'key' => 'license',
    'name' => 'Lisensi & Aktivasi ES256',
    'required_tables' => ['signing_keys', 'activations'],
    'component_keys' => ['activations'],
    'icons' => ['KeyRound'],
    'categories' => [],
    'menus' => [
        [
            'label' => 'Aktivasi & Kunci',
            'subtitle' => 'Token ES256, claim & kunci publik',
            'icon' => 'KeyRound',
            'tone' => 'yellow',
            'to' => '/activations',
            'category' => 'operasional',
            'order_num' => 40,
            'component_key' => 'activations',
            'roles' => ['superadmin', 'owner', 'admin', 'finance', 'marketing', 'software', 'teknisi', 'client'],
        ],
    ],
    'permissions' => [
        ['slug' => 'activations.view', 'component_key' => 'activations', 'description' => 'Melihat riwayat aktivasi dan payload'],
        ['slug' => 'activations.issue', 'component_key' => 'activations', 'description' => 'Menerbitkan secret data / link aktivasi & reset saldo sisa'],
        ['slug' => 'activations.revoke', 'component_key' => 'activations', 'description' => 'Mencabut aktivasi atau lisensi instalasi'],
        ['slug' => 'activations.claim_own', 'component_key' => 'activations', 'description' => 'Meng-claim aktivasi untuk instalasi sekolah milik sendiri'],
        ['slug' => 'signing_keys.view', 'component_key' => 'activations', 'description' => 'Melihat kunci publik penandatanganan aktivasi'],
        ['slug' => 'signing_keys.rotate', 'component_key' => 'activations', 'description' => 'Merotasi pasangan kunci kriptografi aktivasi'],
    ],
];
