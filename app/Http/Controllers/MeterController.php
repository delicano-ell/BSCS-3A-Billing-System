<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMeterRequest;
use App\Http\Requests\UpdateMeterRequest;
use App\Models\Meter;
use App\Services\MeterReadingService;
use App\Services\MeterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MeterController extends Controller
{
    public function __construct(
        private readonly MeterService $meterService,
        private readonly MeterReadingService $meterReadingService,
    ) {}

    public function edit(Meter $meter): Response
    {
        return Inertia::render('meters/edit', [
            'meter' => $this->meterService->editData($meter),
        ]);
    }

    public function update(UpdateMeterRequest $request, Meter $meter): RedirectResponse
    {
        $this->meterService->update($meter, $request->validated());

        return redirect()->route('meter-readings.index')
            ->with('success', 'Meter and customer details updated successfully.');
    }

    public function create(Request $request): Response
    {
        return Inertia::render('meter-readings/index', $this->meterReadingService->list(
            $request->query('search'),
            $request->query('status'),
        ) + [
            'createMeterForm' => [
                'customerTypes' => $this->meterService->customerTypeOptions(),
                'meterNumber' => Meter::nextMeterNumber(),
            ],
            'showCreateMeterDialog' => true,
            'success' => session('success'),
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
