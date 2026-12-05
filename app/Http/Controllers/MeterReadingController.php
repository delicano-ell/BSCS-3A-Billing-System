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
use Symfony\Component\HttpFoundation\StreamedResponse;

class MeterReadingController extends Controller
{
    public function __construct(private readonly MeterReadingService $meterReadingService) {}

    public function index(Request $request): Response
    {
        return Inertia::render('meter-readings/index', $this->meterReadingService->list(
            $request->query('search'),
            $request->query('status'),
        ) + [
            'success' => session('success'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        return response()->streamDownload(
            fn () => $this->meterReadingService->writeCsv(
                $request->query('search'),
                $request->query('status'),
            ),
            'meter-readings.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function create(Request $request): Response
    {
        return Inertia::render('meter-readings/index', $this->meterReadingService->list(
            $request->query('search'),
            $request->query('status'),
        ) + [
            'createForm' => $this->meterReadingService->createFormData(
                $request->query('meter_id'),
                $request->query('task_id'),
            ),
            'showCreateDialog' => true,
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
