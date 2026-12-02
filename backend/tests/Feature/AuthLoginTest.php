<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_berhasil(): void
    {
        $this->seed();

        $this->postJson('/api/v1/auth/login', ['username' => 'admin', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['accessToken', 'tokenType', 'expiresIn', 'user' => ['id', 'username', 'name', 'role', 'status']]]);
    }

    public function test_login_password_salah(): void
    {
        $this->seed();

        $this->postJson('/api/v1/auth/login', ['username' => 'admin', 'password' => 'salah'])
            ->assertStatus(401)
            ->assertJsonPath('success', false);
    }

    public function test_me_butuh_token(): void
    {
        $this->getJson('/api/v1/me')->assertStatus(401);
    }

    public function test_me_dengan_token(): void
    {
        $this->seed();

        $token = $this->postJson('/api/v1/auth/login', ['username' => 'admin', 'password' => 'password'])
            ->json('data.accessToken');

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.username', 'admin');
    }
}
