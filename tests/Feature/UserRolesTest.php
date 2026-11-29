<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_users_are_staff_by_default(): void
    {
        $user = User::factory()->create();

        $this->assertSame(User::ROLE_STAFF, $user->role);
        $this->assertTrue($user->isStaff());
        $this->assertFalse($user->isAdmin());
    }

    public function test_admin_factory_state_creates_an_admin(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertSame(User::ROLE_ADMIN, $admin->role);
        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($admin->isStaff());
    }

    public function test_admin_seeder_can_be_run_more_than_once_without_duplicates(): void
    {
        $seeder = new AdminSeeder;

        $seeder->run();
        $seeder->run();

        $this->assertSame(1, User::query()->where('role', User::ROLE_ADMIN)->count());
        $this->assertTrue(User::query()->where('email', env('ADMIN_EMAIL', 'admin@example.test'))->firstOrFail()->isAdmin());
    }

    public function test_role_cannot_be_set_through_mass_assignment(): void
    {
        $user = User::create([
            'name' => 'Attempted Admin',
            'email' => 'attempted-admin@example.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
        ]);

        $this->assertSame(User::ROLE_STAFF, $user->fresh()->role);
    }
}
