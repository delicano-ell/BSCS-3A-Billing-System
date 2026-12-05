<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_are_forbidden_from_every_users_route(): void
    {
        $this->actingAs(User::factory()->create());
        $user = User::factory()->create();

        foreach ($this->userRoutes($user->id) as [$method, $uri, $data]) {
            $this->call($method, $uri, $data)->assertForbidden();
        }
    }

    public function test_guests_are_redirected_from_every_users_route(): void
    {
        $user = User::factory()->create();

        foreach ($this->userRoutes($user->id) as [$method, $uri, $data]) {
            $this->call($method, $uri, $data)->assertRedirect('/login');
        }
    }

    public function test_admin_can_create_update_and_delete_a_staff_user(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('users.store'), [
            'name' => 'New Staff',
            'email' => 'new-staff@example.test',
            'role' => User::ROLE_STAFF,
            'password' => 'password123',
        ])->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'new-staff@example.test')->firstOrFail();
        $originalPassword = $user->password;
        $this->assertSame(User::ROLE_STAFF, $user->role);

        $this->put(route('users.update', $user), [
            'name' => 'Updated Staff',
            'email' => 'updated-staff@example.test',
            'role' => User::ROLE_STAFF,
            'password' => '',
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Staff',
            'email' => 'updated-staff@example.test',
            'role' => User::ROLE_STAFF,
        ]);
        $this->assertSame($originalPassword, $user->fresh()->password);

        $this->delete(route('users.destroy', $user))
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_user_list_includes_role_summaries_and_opens_create_and_edit_dialogs(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->create(['name' => 'Staff Operator']);
        User::factory()->admin()->create(['name' => 'Second Admin']);
        $this->actingAs($admin);

        $this->get(route('users.index', ['search' => 'staff', 'role' => 'staff']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/index')
                ->where('search', 'staff')
                ->where('role', 'staff')
                ->where('users.total', 1)
                ->where('users.data.0.id', $staff->id)
                ->where('stats.totalAccounts', 3)
                ->where('stats.administratorCount', 2)
                ->where('stats.staffCount', 1));

        $this->get(route('users.create', ['search' => 'staff', 'role' => 'staff']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/index')
                ->where('showCreateDialog', true)
                ->where('search', 'staff')
                ->where('role', 'staff')
                ->has('users.data', 1));

        $this->get(route('users.edit', ['user' => $staff->id, 'search' => 'staff', 'role' => 'staff']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/index')
                ->where('showEditDialog', true)
                ->where('user.id', $staff->id)
                ->has('users.data', 1));
    }

    public function test_user_input_is_normalized_and_email_must_be_unique(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        User::factory()->create(['email' => 'taken@example.test']);

        $this->from(route('users.create'))
            ->post(route('users.store'), [
                'name' => '  <b>New</b>   Staff  ',
                'email' => '  NEW-STAFF@EXAMPLE.TEST ',
                'role' => User::ROLE_STAFF,
                'password' => 'password123',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'name' => 'New Staff',
            'email' => 'new-staff@example.test',
            'role' => User::ROLE_STAFF,
        ]);

        $this->from(route('users.create'))
            ->post(route('users.store'), [
                'name' => 'Duplicate User',
                'email' => ' TAKEN@EXAMPLE.TEST ',
                'role' => User::ROLE_STAFF,
                'password' => 'password123',
            ])
            ->assertRedirect(route('users.create'))
            ->assertSessionHasErrors('email');
    }

    public function test_role_is_not_mass_assignable_but_is_set_explicitly_by_the_controller(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $user = User::create([
            'name' => 'Mass Assignment Test',
            'email' => 'mass-assignment@example.test',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        $this->assertSame(User::ROLE_STAFF, $user->fresh()->role);

        $this->post(route('users.store'), [
            'name' => 'Explicit Admin',
            'email' => 'explicit-admin@example.test',
            'role' => User::ROLE_ADMIN,
            'password' => 'password123',
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'explicit-admin@example.test',
            'role' => User::ROLE_ADMIN,
        ]);
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->from(route('users.index'))
            ->delete(route('users.destroy', $admin))
            ->assertRedirect(route('users.index'))
            ->assertSessionHasErrors([
                'user' => 'You cannot delete your own account.',
            ]);

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_last_admin_cannot_be_deleted_or_demoted(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->from(route('users.index'))
            ->put(route('users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => User::ROLE_STAFF,
                'password' => '',
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHasErrors('role');

        $this->from(route('users.index'))
            ->delete(route('users.destroy', $admin))
            ->assertRedirect(route('users.index'))
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'role' => User::ROLE_ADMIN,
        ]);
    }

    public function test_user_list_search_escapes_wildcards_and_never_shares_password_fields(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $matchingUser = User::factory()->create(['name' => 'Percent% User']);
        User::factory()->create(['name' => 'PercentX User']);

        $this->get(route('users.index', ['search' => '%']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/index')
                ->where('users.total', 1)
                ->where('users.data.0.id', $matchingUser->id)
                ->missing('users.data.0.password')
                ->missing('users.data.0.remember_token'));

        $underscoreUser = User::factory()->create(['name' => 'Under_score User']);
        User::factory()->create(['name' => 'UnderXscore User']);
        $this->get(route('users.index', ['search' => '_']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/index')
                ->where('users.total', 1)
                ->where('users.data.0.id', $underscoreUser->id));

        $this->get(route('users.edit', $matchingUser))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/index')
                ->where('showEditDialog', true)
                ->where('user.id', $matchingUser->id)
                ->missing('user.password')
                ->missing('user.remember_token'));
    }

    /**
     * @return list<array{string, string, array<string, mixed>}>
     */
    private function userRoutes(int $userId): array
    {
        return [
            ['GET', route('users.index'), []],
            ['GET', route('users.create'), []],
            ['POST', route('users.store'), [
                'name' => 'Test User',
                'email' => 'test-user@example.test',
                'role' => User::ROLE_STAFF,
                'password' => 'password123',
            ]],
            ['GET', route('users.edit', $userId), []],
            ['PUT', route('users.update', $userId), [
                'name' => 'Test User',
                'email' => 'test-user@example.test',
                'role' => User::ROLE_STAFF,
            ]],
            ['DELETE', route('users.destroy', $userId), []],
        ];
    }
}
