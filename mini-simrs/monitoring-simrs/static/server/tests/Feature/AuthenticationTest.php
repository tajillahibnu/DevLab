<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_csrf_token_endpoint_returns_a_token(): void
    {
        $this->getJson('/api/csrf-token')
            ->assertOk()
            ->assertJsonStructure(['csrf_token']);
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'operator@example.com',
            'password' => 'password',
        ]);

        $this->postJson('/api/login', [
            'email' => 'operator@example.com',
            'password' => 'password',
        ])->assertOk()->assertJsonPath('user.id', $user->id);

        $this->getJson('/api/me')->assertOk()->assertJsonPath('user.email', 'operator@example.com');
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        User::factory()->create([
            'email' => 'operator@example.com',
            'password' => 'password',
        ]);

        $this->postJson('/api/login', [
            'email' => 'operator@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_protected_endpoints_require_authentication(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/logout')->assertUnauthorized();
    }

    public function test_user_can_logout(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/logout')
            ->assertOk()
            ->assertJson(['message' => 'Logout berhasil.']);

        $this->getJson('/api/me')->assertUnauthorized();
    }
}
