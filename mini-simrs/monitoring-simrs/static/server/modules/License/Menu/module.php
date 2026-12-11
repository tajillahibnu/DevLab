<?php

return [
    'key' => 'license',
    'name' => 'Aktivasi, Saldo & Kunci',
    'required_tables' => ['signing_keys', 'activations'],
    'component_keys' => ['activations'],
    'icons' => ['KeyRound'],
    'categories' => [
        'komersial' => [
            'label' => 'Komersial & Lisensi',
            'to' => '#cat-komersial',
            'order_num' => 20,
            'tone' => 'mint',
        ],
    ],
    'menus' => [
        [
            'label' => 'Aktivasi, Saldo & Kunci',
            'subtitle' => 'Token aktivasi & signing keys',
            'icon' => 'KeyRound',
            'tone' => 'peach',
            'to' => '/activations',
            'category' => 'komersial',
            'order_num' => 20,
            'component_key' => 'activations',
            'roles' => ['superadmin', 'owner', 'admin', 'finance', 'marketing', 'software', 'teknisi', 'client'],
        ],
    ],
    'permissions' => [
        ['slug' => 'activations.view', 'component_key' => 'activations', 'description' => 'Lihat aktivasi'],
        ['slug' => 'activations.issue', 'component_key' => 'activations', 'description' => 'Terbitkan aktivasi'],
        ['slug' => 'activations.revoke', 'component_key' => 'activations', 'description' => 'Cabut aktivasi'],
        ['slug' => 'activations.claim_own', 'component_key' => 'activations', 'description' => 'Klaim aktivasi'],
        ['slug' => 'ledgers.view', 'component_key' => 'activations', 'description' => 'Lihat ledger saldo'],
        ['slug' => 'signing_keys.view', 'component_key' => 'activations', 'description' => 'Lihat signing keys'],
        ['slug' => 'signing_keys.rotate', 'component_key' => 'activations', 'description' => 'Rotasi signing keys'],
    ],
];
