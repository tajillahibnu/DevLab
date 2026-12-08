<?php

namespace Modules\Auth\Support;

use App\Models\User;

final class HospitalRbac
{
    public const ROLE_SUPER_ADMIN = 'superadmin';
    public const ROLE_ADMIN_RS = 'admin_rs';
    public const ROLE_PENDAFTARAN = 'pendaftaran';
    public const ROLE_PERAWAT = 'perawat';
    public const ROLE_DOKTER = 'dokter';
    public const ROLE_FARMASI = 'farmasi';
    public const ROLE_GUDANG = 'gudang';
    public const ROLE_KASIR = 'kasir';
    public const ROLE_HRD = 'hrd';

    public const PERMISSIONS = [
        'rbac.manage' => 'Mengelola menu dinamis, direktori, role, dan hak akses',
        'license.manage' => 'Mengelola aktivasi, request code, dan sinkronisasi lisensi',
        'queue.manage' => 'Mengambil dan memanggil antrean pasien',
        'patients.manage' => 'Mendaftarkan dan memperbarui data master pasien',
        'rajal.view' => 'Melihat kunjungan rawat jalan dan rekam medis',
        'rajal.soap' => 'Mengisi dan memfinalisasi SOAP serta resep dokter',
        'pharmacy.dispense' => 'Memproses resep dan menyerahkan obat',
        'inventory.manage' => 'Mengelola master barang/obat dan mutasi stok',
        'billing.manage' => 'Membuat tagihan dan memproses pembayaran kasir',
        'hris.manage' => 'Mengelola unit/poli, pegawai, dan akun pengguna RS',
        'print.execute' => 'Mencetak dokumen operasional (tunduk pada Print Lock lisensi)',
    ];

    /**
     * @return array<string, array{label: string, permissions: list<string>}>
     */
    public static function roles(): array
    {
        return [
            self::ROLE_SUPER_ADMIN => [
                'label' => 'Super Admin',
                'permissions' => array_keys(self::PERMISSIONS),
            ],
            self::ROLE_ADMIN_RS => [
                'label' => 'Admin IT / Manajemen RS',
                'permissions' => array_values(array_diff(array_keys(self::PERMISSIONS), ['rbac.manage'])),
            ],
            self::ROLE_PENDAFTARAN => [
                'label' => 'Admisi & Pendaftaran',
                'permissions' => ['queue.manage', 'patients.manage', 'rajal.view', 'print.execute'],
            ],
            self::ROLE_PERAWAT => [
                'label' => 'Perawat Poli',
                'permissions' => ['queue.manage', 'rajal.view', 'rajal.soap', 'print.execute'],
            ],
            self::ROLE_DOKTER => [
                'label' => 'Dokter',
                'permissions' => ['rajal.view', 'rajal.soap', 'print.execute'],
            ],
            self::ROLE_FARMASI => [
                'label' => 'Farmasi / Apoteker',
                'permissions' => ['rajal.view', 'pharmacy.dispense', 'inventory.manage', 'print.execute'],
            ],
            self::ROLE_GUDANG => [
                'label' => 'Gudang / Inventaris',
                'permissions' => ['inventory.manage', 'print.execute'],
            ],
            self::ROLE_KASIR => [
                'label' => 'Kasir / Billing',
                'permissions' => ['rajal.view', 'billing.manage', 'print.execute'],
            ],
            self::ROLE_HRD => [
                'label' => 'HRD RS',
                'permissions' => ['hris.manage'],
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

        if ($user->role === self::ROLE_SUPER_ADMIN) {
            return true;
        }

        return in_array($permission, $user->permissions, true);
    }
}
