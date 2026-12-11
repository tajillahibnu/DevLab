<?php

namespace Database\Seeders\License;

use App\Models\User;
use Illuminate\Database\Seeder;
use Modules\Auth\Support\Rbac;
use Modules\License\Services\CryptoSigningService;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $superadmin = User::where('role', Rbac::ROLE_SUPERADMIN)->first();
        if ($superadmin) {
            app(CryptoSigningService::class)->ensureActiveKey($superadmin);
        }
    }
}
