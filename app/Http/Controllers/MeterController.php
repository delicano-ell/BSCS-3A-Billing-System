<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMeterRequest;
use App\Http\Requests\UpdateMeterRequest;
use App\Models\CustomerType;
use App\Models\Meter;
use Illuminate\Http\RedirectResponse;
use App\Services\MeterService;
use Inertia\Inertia;
use Inertia\Response;

class MeterController extends Controller
{
    public function __construct(private readonly MeterService $meterService) {}

    public function edit(Meter $meter): Response
    {
        $meter->load('premise.customer');

        return Inertia::render('meters/edit', [
            'meter' => [
                'id' => $meter->id,
                'meter_number' => $meter->meter_number,
                'account_number' => $meter->premise->customer->account_number,
                'full_name' => $meter->premise->customer->full_name,
                'phone' => $meter->premise->customer->phone ?? '',
                'email' => $meter->premise->customer->email ?? '',
                'street' => $meter->premise->street,
                'barangay' => $meter->premise->barangay,
                'city' => $meter->premise->city,
                'province' => $meter->premise->province,
            ],
        ]);
    }

    public function update(UpdateMeterRequest $request, Meter $meter): RedirectResponse
    {
        $this->meterService->update($meter, $request->validated());

        return redirect()->route('meter-readings.index')
            ->with('success', 'Meter and customer details updated successfully.');
    }

    public function create(): Response
    {
        $customerTypes = CustomerType::query()
            ->orderBy('id')
            ->get()
            ->map(fn (CustomerType $customerType) => [
                'id' => $customerType->id,
                'name' => $customerType->name,
            ]);

        return Inertia::render('meters/create', [
            'customerTypes' => $customerTypes,
        ]);
    }

    public function store(StoreMeterRequest $request): RedirectResponse
    {
        $created = $this->meterService->create($request->validated());

        return redirect()->route('meter-readings.create', [
            'meter_id' => $created['meter']->id,
        ])->with('success', 'Meter created: '.$created['meter_number'].'. Customer account number: '.$created['account_number']);
    }

    public function destroy(Meter $meter): RedirectResponse
    {
        $this->meterService->delete($meter);

        return redirect()->route('meter-readings.create');
    }
}
