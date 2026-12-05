<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(private readonly UserService $userService) {}

    public function index(Request $request): Response
    {
        return Inertia::render('users/index', $this->userService->list(
            $request->query('search'),
            $request->query('role'),
        ));
    }

    public function create(Request $request): Response
    {
        return Inertia::render('users/index', $this->userService->list(
            $request->query('search'),
            $request->query('role'),
        ) + [
            'showCreateDialog' => true,
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $this->userService->create($request->validated());

        return redirect()->route('users.index');
    }

    public function edit(Request $request, User $user): Response
    {
        return Inertia::render('users/index', $this->userService->list(
            $request->query('search'),
            $request->query('role'),
        ) + [
            'user' => $this->userService->editData($user),
            'showEditDialog' => true,
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->userService->update($user, $request->validated());

        return redirect()->route('users.index');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->userService->delete($user, $request->user());

        return redirect()->route('users.index');
    }
}
