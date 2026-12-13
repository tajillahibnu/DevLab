<?php

return [
    'key' => 'academic',
    'name' => 'Kesiswaan & Akademik',
    'required_tables' => ['students', 'classrooms', 'student_assessments'],
    'component_keys' => ['siswa', 'akademik', 'layanan'],
    'icons' => ['GraduationCap', 'BookOpen', 'Activity'],
    'categories' => [
        'akademik' => [
            'label' => 'Akademik & Kesiswaan',
            'to' => '#cat-akademik',
            'order_num' => 10,
            'tone' => 'blue',
        ],
    ],
    'menus' => [
        [
            'label' => 'Data Siswa & NISN',
            'subtitle' => 'Registrasi siswa & penempatan kelas',
            'icon' => 'GraduationCap',
            'tone' => 'mint',
            'to' => '/siswa',
            'category' => 'akademik',
            'order_num' => 15,
            'component_key' => 'siswa',
            'roles' => ['superadmin', 'kepala_sekolah', 'admin_tu', 'wali_kelas', 'bk'],
        ],
        [
            'label' => 'KBM, Nilai & Rapor',
            'subtitle' => 'Rombel, pertemuan KBM, nilai & BK',
            'icon' => 'BookOpen',
            'tone' => 'blue',
            'to' => '/akademik',
            'category' => 'akademik',
            'order_num' => 20,
            'component_key' => 'akademik',
            'roles' => ['superadmin', 'kepala_sekolah', 'admin_tu', 'guru', 'wali_kelas', 'bk'],
        ],
        [
            'label' => 'Layanan Surat & Eskul',
            'subtitle' => 'Katalog surat keterangan, legalisir & eskul',
            'icon' => 'Activity',
            'tone' => 'peach',
            'to' => '/layanan',
            'category' => 'akademik',
            'order_num' => 30,
            'component_key' => 'layanan',
            'roles' => ['superadmin', 'kepala_sekolah', 'admin_tu', 'wali_kelas'],
        ],
    ],
    'permissions' => [
        ['slug' => 'students.manage', 'component_key' => 'siswa', 'description' => 'Registrasi & kelola siswa NISN/NIS'],
        ['slug' => 'academic.view', 'component_key' => 'akademik', 'description' => 'Lihat kelas, KBM, nilai & layanan akademik'],
        ['slug' => 'academic.grade', 'component_key' => 'akademik', 'description' => 'Catat KBM, input nilai/rapor & catatan BK'],
    ],
];
