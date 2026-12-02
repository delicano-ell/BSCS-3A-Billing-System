<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMeterReadingRequest;
use App\Http\Requests\UpdateMeterReadingRequest;
use App\Models\MeterReading;
use App\Services\MeterReadingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MeterReadingController extends Controller
{
    public function __construct(private readonly MeterReadingService $meterReadingService) {}

    public function index(Request $request): Response
    {
        return Inertia::render('meter-readings/index', $this->meterReadingService->list($request->query('search')) + [
            'success' => session('success'),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('meter-readings/create', $this->meterReadingService->createFormData(
            $request->query('meter_id'),
            $request->query('task_id'),
        ) + [
            'success' => session('success'),
        ]);
    }

    public function edit(MeterReading $meterReading): Response|RedirectResponse
    {
        return Inertia::render('meter-readings/edit', [
            'reading' => $this->meterReadingService->editData($meterReading),
        ]);
    }

    public function store(StoreMeterReadingRequest $request): RedirectResponse
    {
        $this->meterReadingService->record($request->validated());

        return redirect()->route('meter-readings.index');
    }

    public function update(
        UpdateMeterReadingRequest $request,
        MeterReading $meterReading,
    ): RedirectResponse {
        $this->meterReadingService->update($meterReading, $request->validated());

        return redirect()->route('meter-readings.index');
    }

    public function destroy(MeterReading $meterReading): RedirectResponse
    {
        $this->meterReadingService->delete($meterReading);

        return redirect()->route('meter-readings.index');
    }
}
