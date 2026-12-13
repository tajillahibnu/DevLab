<?php

namespace Modules\Auth\Support;

use App\Models\User;

final class Rbac
{
    public const ROLE_SUPERADMIN = 'superadmin';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_OWNER = 'owner';
    public const ROLE_FINANCE = 'finance';
    public const ROLE_MARKETING = 'marketing';
    public const ROLE_SOFTWARE = 'software';
    public const ROLE_HARDWARE = 'hardware';
    public const ROLE_CLIENT = 'client';
    public const ROLE_TEKNISI = 'teknisi';

    public const PERMISSIONS = [
        'rbac.manage' => 'Mengelola menu dinamis, direktori, role, dan hak akses',
        'dashboard.view' => 'Melihat ringkasan dashboard monitoring sekolah',
        'users.view' => 'Melihat daftar pengguna & peran',
        'users.manage' => 'Membuat dan mengubah pengguna & peran',
        'organizations.view' => 'Melihat data sekolah dan yayasan',
        'organizations.manage' => 'Membuat dan mengubah data sekolah dan yayasan',
        'installations.view' => 'Melihat instalasi server Sekolah Client',
        'installations.manage' => 'Mengelola instalasi, token API, dan status sekolah klien',
        'installations.hardware' => 'Mengelola catatan kesiapan perangkat keras sekolah',
        'packages.view' => 'Melihat master paket lisensi dan saldo',
        'packages.manage' => 'Mengelola master paket lisensi dan saldo',
        'orders.view' => 'Melihat daftar order dan status pembayaran',
        'orders.create' => 'Membuat order paket untuk sekolah klien',
        'orders.verify' => 'Memverifikasi atau menolak pembayaran order',
        'activations.view' => 'Melihat riwayat aktivasi dan payload',
        'activations.issue' => 'Menerbitkan secret data / link aktivasi & reset saldo sisa',
        'activations.revoke' => 'Mencabut aktivasi atau lisensi instalasi',
        'activations.claim_own' => 'Meng-claim aktivasi untuk instalasi sekolah milik sendiri',
        'ledgers.view' => 'Melihat riwayat saldo & catatan penanganan saldo sisa',
        'signing_keys.view' => 'Melihat kunci publik penandatanganan aktivasi',
        'signing_keys.rotate' => 'Merotasi pasangan kunci kriptografi aktivasi',
        'audit_logs.view' => 'Melihat jejak audit aktivitas sistem',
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
                'description' => 'Akses penuh untuk pengembangan dan pemeliharaan sistem.',
                'permissions' => array_keys(self::PERMISSIONS),
            ],
            self::ROLE_OWNER => [
                'label' => 'Owner',
                'scope' => 'internal',
                'description' => 'Pemilik produk dengan kontrol eksekutif, audit, dan otorisasi penuh operasional.',
                'permissions' => array_values(array_diff(array_keys(self::PERMISSIONS), ['rbac.manage'])),
            ],
            self::ROLE_ADMIN => [
                'label' => 'Admin',
                'scope' => 'internal',
                'description' => 'Pengelola operasional harian sekolah klien, paket, order, dan pengguna non-owner.',
                'permissions' => [
                    'dashboard.view', 'users.view', 'users.manage',
                    'organizations.view', 'organizations.manage',
                    'installations.view', 'installations.manage', 'installations.hardware',
                    'packages.view', 'packages.manage',
                    'orders.view', 'orders.create', 'orders.verify',
                    'activations.view', 'activations.issue', 'activations.revoke',
                    'ledgers.view', 'signing_keys.view', 'audit_logs.view',
                ],
            ],
            self::ROLE_FINANCE => [
                'label' => 'Finance',
                'scope' => 'internal',
                'description' => 'Verifikasi pembayaran, pengawasan saldo sisa, dan pencatatan penyelesaian keuangan.',
                'permissions' => [
                    'dashboard.view',
                    'organizations.view', 'installations.view', 'packages.view',
                    'orders.view', 'orders.verify',
                    'activations.view', 'activations.issue',
                    'ledgers.view', 'audit_logs.view',
                ],
            ],
            self::ROLE_MARKETING => [
                'label' => 'Marketing',
                'scope' => 'internal',
                'description' => 'Akuisisi sekolah/yayasan, pembuatan order paket, dan pemantauan status klien.',
                'permissions' => [
                    'dashboard.view',
                    'organizations.view', 'organizations.manage',
                    'installations.view', 'packages.view',
                    'orders.view', 'orders.create',
                    'activations.view',
                ],
            ],
            self::ROLE_SOFTWARE => [
                'label' => 'Software',
                'scope' => 'internal',
                'description' => 'Tim software untuk manajemen instalasi, kunci kriptografi, dan penerbitan aktivasi.',
                'permissions' => [
                    'dashboard.view',
                    'organizations.view',
                    'installations.view', 'installations.manage',
                    'packages.view', 'orders.view',
                    'activations.view', 'activations.issue', 'activations.revoke',
                    'ledgers.view', 'signing_keys.view', 'signing_keys.rotate',
                    'audit_logs.view',
                ],
            ],
            self::ROLE_HARDWARE => [
                'label' => 'Hardware',
                'scope' => 'internal',
                'description' => 'Tim hardware untuk inventarisasi server sekolah, kiosk anjungan, printer, dan kesiapan lokal.',
                'permissions' => [
                    'dashboard.view',
                    'organizations.view',
                    'installations.view', 'installations.hardware',
                ],
            ],
            self::ROLE_TEKNISI => [
                'label' => 'Teknisi',
                'scope' => 'internal',
                'description' => 'Teknisi implementasi lapangan untuk setup instalasi sekolah, request code, dan pengecekan aktivasi.',
                'permissions' => [
                    'dashboard.view',
                    'organizations.view',
                    'installations.view', 'installations.manage', 'installations.hardware',
                    'packages.view', 'orders.view',
                    'activations.view', 'activations.issue',
                    'ledgers.view', 'signing_keys.view',
                ],
            ],
            self::ROLE_CLIENT => [
                'label' => 'Client (Sekolah)',
                'scope' => 'client',
                'description' => 'Akses terbatas khusus sekolah/yayasan sendiri untuk melihat paket, order, dan claim aktivasi.',
                'permissions' => [
                    'dashboard.view',
                    'organizations.view',
                    'installations.view',
                    'packages.view',
                    'orders.view',
                    'activations.view',
                    'activations.claim_own',
                    'ledgers.view',
                    'signing_keys.view',
                ],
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

    public static function isValidRole(string $role): bool
    {
        return array_key_exists($role, self::roles());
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
