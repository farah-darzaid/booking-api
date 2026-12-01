<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_log_in_and_use_the_token(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass']);

        $token = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret-pass',
        ])->assertOk()->assertJsonStructure(['token', 'token_type'])->json('token');

        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()->assertJson(['email' => $user->email]);
    }

    public function test_wrong_credentials_are_rejected(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass']);

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(401)->assertJson(['code' => 'invalid_credentials']);

        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'x'])
            ->assertStatus(401);
    }

    public function test_logout_revokes_the_token(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass']);

        $token = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'secret-pass',
        ])->json('token');

        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_admin_routes_require_authentication(): void
    {
        $this->getJson('/api/admin/services')->assertUnauthorized();
        $this->getJson('/api/admin/bookings')->assertUnauthorized();
        $this->getJson('/api/admin/working-hours')->assertUnauthorized();
        $this->getJson('/api/admin/holidays')->assertUnauthorized();
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }
}
