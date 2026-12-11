<?php

namespace Database\Seeders\Template;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Support\HospitalRbac;
use Modules\Template\Models\Role;
use Modules\Template\Services\RbacSyncService;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $superAdminUser = User::updateOrCreate(
            ['email' => 'superadmin@rsharapansehat.id'],
            [
                'name' => 'Super Admin SIMRS',
                'username' => 'superadmin',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_SUPER_ADMIN,
                'is_active' => true,
            ]
        );

        $adminRsUser = User::updateOrCreate(
            ['email' => 'admin.rs@rsharapansehat.id'],
            [
                'name' => 'Admin IT RS',
                'username' => 'admin.rs',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_ADMIN_RS,
                'is_active' => true,
            ]
        );

        $dokterUser = User::updateOrCreate(
            ['email' => 'dokter@rsharapansehat.id'],
            [
                'name' => 'dr. Anisa Pratama',
                'username' => 'dokter',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_DOKTER,
                'is_active' => true,
            ]
        );

        $perawatUser = User::updateOrCreate(
            ['email' => 'perawat@rsharapansehat.id'],
            [
                'name' => 'Ns. Rina Kartika',
                'username' => 'perawat',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_PERAWAT,
                'is_active' => true,
            ]
        );

        $farmasiUser = User::updateOrCreate(
            ['email' => 'farmasi@rsharapansehat.id'],
            [
                'name' => 'Apt. Budi Santoso',
                'username' => 'farmasi',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_FARMASI,
                'is_active' => true,
            ]
        );

        $kasirUser = User::updateOrCreate(
            ['email' => 'kasir@rsharapansehat.id'],
            [
                'name' => 'Kasir Utama',
                'username' => 'kasir',
                'password' => Hash::make('password'),
                'role' => HospitalRbac::ROLE_KASIR,
                'is_active' => true,
            ]
        );

        $rbac = app(RbacSyncService::class);
        foreach ([$superAdminUser, $adminRsUser, $dokterUser, $perawatUser, $farmasiUser, $kasirUser] as $u) {
            $rbac->syncUserDefaultRole($u);
        }

        // Contoh multi-role: Superadmin dapat simulasi Admin RS & Dokter; Admin RS juga pegang HRD
        $roleIdsBySlug = Role::pluck('id', 'slug');
        if (isset($roleIdsBySlug['superadmin'], $roleIdsBySlug['admin_rs'], $roleIdsBySlug['dokter'])) {
            $superAdminUser->roles()->syncWithoutDetaching([
                $roleIdsBySlug['admin_rs'] => ['is_primary' => false],
                $roleIdsBySlug['dokter'] => ['is_primary' => false],
            ]);
        }
        if (isset($roleIdsBySlug['admin_rs'], $roleIdsBySlug['hrd'])) {
            $adminRsUser->roles()->syncWithoutDetaching([
                $roleIdsBySlug['hrd'] => ['is_primary' => false],
            ]);
        }
    }
}
