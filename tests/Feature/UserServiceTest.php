<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UserServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_user_with_the_explicit_role(): void
    {
        $user = app(UserService::class)->create([
            'name' => 'New Staff',
            'email' => 'new-staff@example.test',
            'password' => 'password123',
            'role' => User::ROLE_STAFF,
        ]);

        $this->assertSame(User::ROLE_STAFF, $user->role);
        $this->assertTrue(password_verify('password123', $user->password));
    }

    public function test_it_cleans_dirty_user_name_and_email_without_http(): void
    {
        $user = app(UserService::class)->create([
            'name' => "  <b>New</b>\t  Staff ",
            'email' => '  NEW.STAFF@EXAMPLE.TEST ',
            'password' => 'password123',
            'role' => User::ROLE_STAFF,
        ]);

        $this->assertSame('New Staff', $user->name);
        $this->assertSame('new.staff@example.test', $user->email);
    }

    public function test_it_does_not_clean_password_whitespace(): void
    {
        $password = '  pass word  ';
        $user = app(UserService::class)->create([
            'name' => 'Password Test',
            'email' => 'password-test@example.test',
            'password' => $password,
            'role' => User::ROLE_STAFF,
        ]);

        $this->assertTrue(password_verify($password, $user->password));
        $this->assertFalse(password_verify(trim($password), $user->password));
    }

    public function test_it_rejects_an_overlong_name_or_unknown_role_without_saving(): void
    {
        $initialCount = User::query()->count();

        foreach ([
            ['name' => str_repeat('a', 256), 'role' => User::ROLE_STAFF],
            ['name' => 'Invalid Role', 'role' => 'superadmin'],
        ] as $invalidFields) {
            try {
                app(UserService::class)->create(array_merge([
                    'name' => 'Valid Name',
                    'email' => 'valid@example.test',
                    'password' => 'password123',
                    'role' => User::ROLE_STAFF,
                ], $invalidFields));
                $this->fail('Invalid user input should be rejected.');
            } catch (ValidationException) {
                $this->assertSame($initialCount, User::query()->count());
            }
        }
    }

    public function test_it_updates_a_user_and_only_changes_a_filled_password(): void
    {
        $user = User::factory()->create(['password' => 'original-password']);
        $service = app(UserService::class);
        $originalPassword = $user->password;

        $service->update($user, [
            'name' => 'Updated User',
            'email' => 'updated@example.test',
            'role' => User::ROLE_STAFF,
            'password' => '',
        ]);
        $this->assertSame($originalPassword, $user->fresh()->password);

        $service->update($user, [
            'name' => 'Updated User',
            'email' => 'updated@example.test',
            'role' => User::ROLE_STAFF,
            'password' => 'new-password',
        ]);

        $this->assertTrue(password_verify('new-password', $user->fresh()->password));
    }

    public function test_it_rejects_demoting_or_deleting_the_last_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $actor = User::factory()->create();
        $service = app(UserService::class);

        try {
            $service->update($admin, [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => User::ROLE_STAFF,
                'password' => '',
            ]);
            $this->fail('The last admin should not be demoted.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'The last remaining admin cannot be changed to staff.',
                $exception->errors()['role'][0],
            );
        }

        try {
            $service->delete($admin, $actor);
            $this->fail('The last admin should not be deleted.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'The last remaining admin cannot be deleted.',
                $exception->errors()['user'][0],
            );
        }
    }

    public function test_it_rejects_deleting_the_actor_account(): void
    {
        $actor = User::factory()->admin()->create();
        User::factory()->admin()->create();

        try {
            app(UserService::class)->delete($actor, $actor);
            $this->fail('The actor should not be able to delete their own account.');
        } catch (ValidationException $exception) {
            $this->assertSame('You cannot delete your own account.', $exception->errors()['user'][0]);
        }
    }
}
