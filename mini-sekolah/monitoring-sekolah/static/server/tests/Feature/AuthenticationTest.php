<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Support\Rbac;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_logout_and_me_flow_works_with_seeded_or_created_user(): void
    {
        $user = User::factory()->create([
            'username' => 'admin_test',
            'email' => 'admin.test@id-grow.id',
            'password' => Hash::make('secret123'),
            'role' => Rbac::ROLE_ADMIN,
        ]);

        $this->postJson('/api/login', [
            'identity' => $user->username,
            'password' => 'secret123',
        ])->assertOk()
            ->assertJsonPath('user.email', 'admin.test@id-grow.id');

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $this->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'nonaktif@id-grow.id',
            'password' => Hash::make('secret123'),
            'is_active' => false,
        ]);

        $this->postJson('/api/login', [
            'identity' => 'nonaktif@id-grow.id',
            'password' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors('identity');
    }
}
