<?php

namespace App\Http\Controllers;

use App\Models\CustomerType;
use App\Models\RateSchedule;
use App\Services\BillingSetupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingSetupController extends Controller
{
    public function __construct(private readonly BillingSetupService $billingSetupService) {}

    public function index(): Response
    {
        return Inertia::render('billing-setup/index', $this->billingSetupService->pageData() + [
            'success' => session('success'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->billingSetupService->createCustomerType($request->all());

        return redirect()->route('billing-setup.index')
            ->with('success', 'Customer type added successfully.');
    }

    public function updateCustomerType(Request $request, CustomerType $customerType): RedirectResponse
    {
        $this->billingSetupService->updateCustomerType($customerType, $request->all());

        return redirect()->route('billing-setup.index')
            ->with('success', 'Customer type updated successfully.');
    }

    public function destroyCustomerType(CustomerType $customerType): RedirectResponse
    {
        $this->billingSetupService->deleteCustomerType($customerType);

        return redirect()->route('billing-setup.index')
            ->with('success', 'Customer type deleted successfully.');
    }

    public function storeRateSchedule(Request $request): RedirectResponse
    {
        $this->billingSetupService->createRateSchedule($request->all());

        return redirect()->route('billing-setup.index')
            ->with('success', 'Rate schedule added successfully.');
    }

    public function updateRateSchedule(Request $request, RateSchedule $rateSchedule): RedirectResponse
    {
        $createdNewVersion = $this->billingSetupService->updateRateSchedule($rateSchedule, $request->all());

        return redirect()->route('billing-setup.index')
            ->with(
                'success',
                $createdNewVersion
                    ? 'New rate version added. Existing bills keep their original rates.'
                    : 'Rate schedule updated successfully.',
            );
    }

    public function destroyRateSchedule(RateSchedule $rateSchedule): RedirectResponse
    {
        $this->billingSetupService->deleteRateSchedule($rateSchedule);

        return redirect()->route('billing-setup.index')
            ->with('success', 'Rate schedule deleted successfully.');
    }
}
