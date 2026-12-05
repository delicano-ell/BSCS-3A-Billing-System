<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBillingPeriodRequest;
use App\Services\BillingPeriodService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingPeriodController extends Controller
{
    public function index(Request $request, BillingPeriodService $billingPeriodService): Response
    {
        return Inertia::render('billing-periods/index', $billingPeriodService->list(
            $request->query('search'),
            $request->query('status'),
        ) + [
            'success' => session('success'),
        ]);
    }

    public function create(Request $request, BillingPeriodService $billingPeriodService): Response
    {
        return Inertia::render('billing-periods/index', $billingPeriodService->list(
            $request->query('search'),
            $request->query('status'),
        ) + [
            'showCreateDialog' => true,
        ]);
    }

    public function store(StoreBillingPeriodRequest $request, BillingPeriodService $billingPeriodService): RedirectResponse
    {
        $billingPeriodService->create($request->validated());

        return redirect()->route('billing-periods.index');
    }
}
