<?php

namespace Modules\Auth\Support;

use App\Models\User;

final class SchoolRbac
{
    public const ROLE_SUPERADMIN = 'superadmin';
    public const ROLE_KEPALA_SEKOLAH = 'kepala_sekolah';
    public const ROLE_ADMIN_TU = 'admin_tu';
    public const ROLE_GURU = 'guru';
    public const ROLE_WALI_KELAS = 'wali_kelas';
    public const ROLE_BK = 'bk';
    public const ROLE_PUSTAKAWAN_SARPRAS = 'pustakawan_sarpras';
    public const ROLE_BENDAHARA = 'bendahara';
    public const ROLE_HRD = 'hrd';

    public const PERMISSIONS = [
        'rbac.manage' => 'Mengelola menu dinamis, direktori, role, dan hak akses',
        'license.manage' => 'Mengelola konfigurasi instalasi & aktivasi lisensi sekolah',
        'print.execute' => 'Mencetak tiket antrean, rapor, kartu pelajar & kwitansi SPP',
        'hris.manage' => 'Mengelola jurusan/unit, ruang kelas, guru & tendik, jadwal mengajar & presensi',
        'queue.manage' => 'Mengelola loket antrean TU, PPDB & reservasi wali murid',
        'students.manage' => 'Mengelola registrasi siswa, NISN/NIS & penempatan rombel',
        'academic.view' => 'Melihat data siswa, kelas, mapel, KBM, nilai & layanan akademik',
        'academic.grade' => 'Mengisi KBM, penilaian/rapor, catatan BK & layanan akademik',
        'inventory.manage' => 'Mengelola sarpras, buku perpustakaan, stok & peminjaman',
        'billing.manage' => 'Mengelola sumber dana (BOS/Beasiswa), tagihan SPP & pembayaran',
    ];

    /**
     * @return array<string, array{label: string, scope: string, description: string, permissions: list<string>}>
     */
    public static function roles(): array
    {
        return [
            self::ROLE_SUPERADMIN => [
                'label' => 'Superadmin (Dev)',
                'scope' => 'internal',
                'description' => 'Akses penuh manajemen sistem, menu, role & modul sekolah.',
                'permissions' => array_keys(self::PERMISSIONS),
            ],
            self::ROLE_KEPALA_SEKOLAH => [
                'label' => 'Kepala Sekolah',
                'scope' => 'internal',
                'description' => 'Pimpinan sekolah dengan akses operasional penuh & lisensi.',
                'permissions' => array_values(array_diff(array_keys(self::PERMISSIONS), ['rbac.manage'])),
            ],
            self::ROLE_ADMIN_TU => [
                'label' => 'Admin Tata Usaha',
                'scope' => 'internal',
                'description' => 'Pendaftaran siswa baru, antrean TU/PPDB, layanan surat & cetak.',
                'permissions' => ['print.execute', 'queue.manage', 'students.manage', 'academic.view', 'hris.manage'],
            ],
            self::ROLE_GURU => [
                'label' => 'Guru Mata Pelajaran',
                'scope' => 'internal',
                'description' => 'Pelaksanaan KBM, presensi kelas & pengisian nilai mata pelajaran.',
                'permissions' => ['print.execute', 'academic.view', 'academic.grade'],
            ],
            self::ROLE_WALI_KELAS => [
                'label' => 'Wali Kelas',
                'scope' => 'internal',
                'description' => 'Pengelolaan rombel, finalisasi rapor siswa & koordinasi wali murid.',
                'permissions' => ['print.execute', 'academic.view', 'academic.grade', 'students.manage'],
            ],
            self::ROLE_BK => [
                'label' => 'Guru BK / Kesiswaan',
                'scope' => 'internal',
                'description' => 'Bimbingan konseling, catatan prestasi/pelanggaran & pembinaan siswa.',
                'permissions' => ['print.execute', 'academic.view', 'academic.grade', 'queue.manage'],
            ],
            self::ROLE_PUSTAKAWAN_SARPRAS => [
                'label' => 'Pustakawan & Sarpras',
                'scope' => 'internal',
                'description' => 'Inventarisasi sarpras, koleksi perpustakaan & sirkulasi peminjaman.',
                'permissions' => ['print.execute', 'academic.view', 'inventory.manage'],
            ],
            self::ROLE_BENDAHARA => [
                'label' => 'Bendahara / Kasir SPP',
                'scope' => 'internal',
                'description' => 'Penerbitan tagihan SPP, pembayaran cicilan & klaim dana BOS/Beasiswa.',
                'permissions' => ['print.execute', 'academic.view', 'billing.manage', 'queue.manage'],
            ],
            self::ROLE_HRD => [
                'label' => 'HRD / Kepegawaian',
                'scope' => 'internal',
                'description' => 'Manajemen data guru/tendik, NUPTK/sertifikasi, jadwal mengajar & presensi.',
                'permissions' => ['print.execute', 'academic.view', 'hris.manage'],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function roleNames(): array
    {
        return array_keys(self::roles());
    }

    /**
     * @return list<string>
     */
    public static function permissionsFor(string $role): array
    {
        return self::roles()[$role]['permissions'] ?? [];
    }

    public static function hasPermission(User $user, string $permission): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->role === self::ROLE_SUPERADMIN) {
            return true;
        }

        return in_array($permission, $user->permissions, true);
    }
}
