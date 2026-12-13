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
        $rbac = app(RbacSyncService::class);
        $accounts = [
            ['Superadmin Dev', 'superadmin', 'superadmin@id-grow.id', Rbac::ROLE_SUPERADMIN],
            ['Owner Produk', 'owner', 'owner@id-grow.id', Rbac::ROLE_OWNER],
            ['Admin Operasional', 'admin', 'admin@id-grow.id', Rbac::ROLE_ADMIN],
            ['Finance Billing', 'finance', 'finance@id-grow.id', Rbac::ROLE_FINANCE],
            ['Marketing Sekolah', 'marketing', 'marketing@id-grow.id', Rbac::ROLE_MARKETING],
            ['Software Engineer', 'software', 'software@id-grow.id', Rbac::ROLE_SOFTWARE],
            ['Hardware Engineer', 'hardware', 'hardware@id-grow.id', Rbac::ROLE_HARDWARE],
            ['Teknisi Lapangan', 'teknisi', 'teknisi@id-grow.id', Rbac::ROLE_TEKNISI],
        ];

        foreach ($accounts as [$name, $username, $email, $roleSlug]) {
            $role = Role::where('slug', $roleSlug)->first();
            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'username' => $username,
                    'password' => Hash::make('password'),
                    'role' => $roleSlug,
                    'active_role_id' => $role?->id,
                    'is_active' => true,
                ]
            );
            $rbac->syncUserDefaultRole($user);
        }
    }
}
