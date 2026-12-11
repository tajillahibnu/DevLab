<?php

namespace Database\Seeders\Template;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Support\Rbac;
use Modules\Template\Models\Role;
use Modules\Template\Services\RbacSyncService;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $superadmin = User::updateOrCreate(
            ['email' => 'superadmin@id-grow.id'],
            [
                'name' => 'Superadmin Dev',
                'username' => 'superadmin',
                'password' => Hash::make('password'),
                'role' => Rbac::ROLE_SUPERADMIN,
                'is_active' => true,
            ]
        );

        $finance = User::updateOrCreate(
            ['email' => 'finance@id-grow.id'],
            [
                'name' => 'Finance Verifier',
                'username' => 'finance',
                'password' => Hash::make('password'),
                'role' => Rbac::ROLE_FINANCE,
                'is_active' => true,
            ]
        );

        $rbac = app(RbacSyncService::class);
        foreach ([$superadmin, $finance] as $u) {
            $rbac->syncUserDefaultRole($u);
        }

        $roleIdsBySlug = Role::pluck('id', 'slug');
        if (isset($roleIdsBySlug['admin'], $roleIdsBySlug['finance'])) {
            $superadmin->roles()->syncWithoutDetaching([
                $roleIdsBySlug['admin'] => ['is_primary' => false],
                $roleIdsBySlug['finance'] => ['is_primary' => false],
            ]);
        }
    }
}
