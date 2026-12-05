<?php

namespace App\Services;

use App\Models\User;
use App\Rules\UserRules;
use App\Support\InputCleaner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UserService
{
    /**
     * @return array{users: LengthAwarePaginator, search: string, role: string, stats: array{totalAccounts: int, administratorCount: int, staffCount: int}}
     */
    public function list(mixed $search = null, mixed $role = 'all'): array
    {
        $term = $this->cleanSearch($search);
        $role = $this->cleanRole($role);
        $counts = DB::table('users')
            ->selectRaw('COUNT(*) AS total_accounts')
            ->selectRaw('SUM(CASE WHEN role = ? THEN 1 ELSE 0 END) AS administrator_count', [User::ROLE_ADMIN])
            ->selectRaw('SUM(CASE WHEN role = ? THEN 1 ELSE 0 END) AS staff_count', [User::ROLE_STAFF])
            ->first();

        return [
            'users' => User::query()
                ->select(['id', 'name', 'email', 'role'])
                ->search($term)
                ->when($role !== 'all', fn ($query) => $query->where('role', $role))
                ->orderBy('name')
                ->paginate((int) config('billing.users_per_page'))
                ->withQueryString(),
            'search' => $term,
            'role' => $role,
            'stats' => [
                'totalAccounts' => (int) $counts->total_accounts,
                'administratorCount' => (int) $counts->administrator_count,
                'staffCount' => (int) $counts->staff_count,
            ],
        ];
    }

    /**
     * @return array{id: int, name: string, email: string, role: string}
     */
    public function editData(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'role']);
    }

    /**
     * @param  array{name: string, email: string}  $data
     */
    public function updateProfile(User $user, array $data): void
    {
        $data = $this->cleanInput($data);
        $user->fill($data);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();
    }

    public function deleteAccount(User $user): void
    {
        $user->delete();
    }

    /**
     * @param  array{name: string, email: string, password: string, role: string}  $data
     */
    public function create(array $data): User
    {
        $data = $this->cleanInput($data);
        $validated = Validator::make($data, UserRules::create(), UserRules::messages())->validate();

        $user = new User;
        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->password = $validated['password'];
        $user->role = $validated['role'];
        $user->save();

        return $user;
    }

    /**
     * @param  array{name: string, email: string, role: string, password?: string|null}  $data
     */
    public function update(User $user, array $data): void
    {
        $data = $this->cleanInput($data);
        $validated = Validator::make($data, UserRules::update($user), UserRules::messages())->validate();

        DB::transaction(function () use ($validated, $user): void {
            $admins = $this->lockAdmins();
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->role === User::ROLE_ADMIN && $validated['role'] === User::ROLE_STAFF && $admins->count() <= 1) {
                throw ValidationException::withMessages([
                    'role' => 'The last remaining admin cannot be changed to staff.',
                ]);
            }

            $user->name = $validated['name'];
            $user->email = $validated['email'];
            $user->role = $validated['role'];

            if (filled($validated['password'] ?? null)) {
                $user->password = $validated['password'];
            }

            $user->update();
        });
    }

    public function delete(User $user, User $actor): void
    {
        DB::transaction(function () use ($actor, $user): void {
            $admins = $this->lockAdmins();
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->role === User::ROLE_ADMIN && $admins->count() <= 1) {
                throw ValidationException::withMessages([
                    'user' => 'The last remaining admin cannot be deleted.',
                ]);
            }

            if ($actor->is($user)) {
                throw ValidationException::withMessages([
                    'user' => 'You cannot delete your own account.',
                ]);
            }

            $user->delete();
        });
    }

    /**
     * Lock all current admins so concurrent updates or deletes cannot remove the final admin.
     *
     * @return Collection<int, User>
     */
    private function lockAdmins(): Collection
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function cleanInput(array $data): array
    {
        if (array_key_exists('name', $data)) {
            $data['name'] = InputCleaner::text($data['name']);
        }

        if (array_key_exists('email', $data)) {
            $data['email'] = InputCleaner::email($data['email']);
        }

        if (array_key_exists('role', $data)) {
            $data['role'] = InputCleaner::text($data['role']);
        }

        return $data;
    }

    private function cleanSearch(mixed $search): string
    {
        if (! is_string($search)) {
            return '';
        }

        return mb_substr(InputCleaner::text($search), 0, 100);
    }

    private function cleanRole(mixed $role): string
    {
        return is_string($role) && in_array($role, ['all', User::ROLE_ADMIN, User::ROLE_STAFF], true)
            ? $role
            : 'all';
    }
}
