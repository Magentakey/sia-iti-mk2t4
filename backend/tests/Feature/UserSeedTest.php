<?php

namespace Tests\Feature;

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_one_user_per_role(): void
    {
        $this->seed();

        foreach (Role::cases() as $role) {
            $this->assertDatabaseHas('users', ['role' => $role->value]);
        }
    }
}
