<?php

namespace Database\Seeders\Template;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Support\SchoolRbac;
use Modules\Template\Models\Role;
use Modules\Template\Services\RbacSyncService;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $rbac = app(RbacSyncService::class);
        $accounts = [
            ['Superadmin Sekolah', 'superadmin', 'superadmin@sman1harapan.sch.id', SchoolRbac::ROLE_SUPERADMIN],
            ['Kepala Sekolah', 'kepsek', 'kepsek@sman1harapan.sch.id', SchoolRbac::ROLE_KEPALA_SEKOLAH],
            ['Admin Tata Usaha', 'admin.tu', 'tu@sman1harapan.sch.id', SchoolRbac::ROLE_ADMIN_TU],
            ['Guru Mata Pelajaran', 'guru', 'guru@sman1harapan.sch.id', SchoolRbac::ROLE_GURU],
            ['Wali Kelas X-A', 'walikelas', 'walikelas@sman1harapan.sch.id', SchoolRbac::ROLE_WALI_KELAS],
            ['Guru Bimbingan Konseling', 'bk', 'bk@sman1harapan.sch.id', SchoolRbac::ROLE_BK],
            ['Pustakawan & Sarpras', 'sarpras', 'sarpras@sman1harapan.sch.id', SchoolRbac::ROLE_PUSTAKAWAN_SARPRAS],
            ['Bendahara SPP', 'bendahara', 'bendahara@sman1harapan.sch.id', SchoolRbac::ROLE_BENDAHARA],
            ['HRD Kepegawaian', 'hrd', 'hrd@sman1harapan.sch.id', SchoolRbac::ROLE_HRD],
        ];

        $allRoleIds = Role::where('is_active', true)->pluck('id')->all();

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

            if ($roleSlug === SchoolRbac::ROLE_SUPERADMIN && $role && count($allRoleIds) > 0) {
                $payload = [];
                foreach ($allRoleIds as $rid) {
                    $payload[$rid] = ['is_primary' => ((int) $rid === (int) $role->id)];
                }
                $user->roles()->sync($payload);
            }
        }
    }
}
