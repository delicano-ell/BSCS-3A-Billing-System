<?php

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRequest;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Services\DashboardService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboardService,
        private readonly AdminDashboardService $adminDashboardService,
    ) {}

    public function __invoke(DashboardRequest $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        if ($user->isAdmin()) {
            return Inertia::render(
                'dashboard/admin',
                $this->adminDashboardService->forAdmin($user, $request->validated('period')),
            );
        }

        return Inertia::render('dashboard/staff', $this->dashboardService->forStaff($user));
    }
}