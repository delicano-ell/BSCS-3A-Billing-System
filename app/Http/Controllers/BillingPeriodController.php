<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBillingPeriodRequest;
use App\Services\BillingPeriodService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class BillingPeriodController extends Controller
{
    public function index(BillingPeriodService $billingPeriodService): Response
    {
        return Inertia::render('billing-periods/index', [
            'periods' => $billingPeriodService->list(),
            'success' => session('success'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('billing-periods/create');
    }

    public function store(StoreBillingPeriodRequest $request, BillingPeriodService $billingPeriodService): RedirectResponse
    {
        $billingPeriodService->create($request->validated());

        return redirect()->route('billing-periods.index');
    }
}
