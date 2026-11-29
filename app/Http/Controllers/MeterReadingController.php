<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMeterReadingRequest;
use App\Http\Requests\UpdateMeterReadingRequest;
use App\Models\Meter;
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
        $search = $this->searchTerm($request);

        $readings = MeterReading::query()
            ->with('meter.premise.customer')
            ->search($search)
            ->orderByDesc('reading_date')
            ->orderByDesc('id')
            ->paginate($this->meterReadingService->itemsPerPage())
            ->withQueryString();
        $pageFlags = $this->meterReadingService->pageFlags($readings->getCollection());

        $readings->through(fn (MeterReading $reading) => $reading->toListItem(
            in_array($reading->id, $pageFlags['billed_reading_ids'], true),
            in_array($reading->meter->id, $pageFlags['disconnected_meter_ids'], true),
        ));

        return Inertia::render('meter-readings/index', [
            'readings' => $readings,
            'search' => $search,
            'success' => session('success'),
        ]);
    }
   

    public function create(Request $request): Response
    {
        // Load the most recent reading per meter so the form can show the correct previous value.
        $meters = Meter::where('is_active', true)
            ->with('premise.customer')
            ->with(['meterReadings' => fn ($query) => $query
                ->orderByDesc('reading_date')
                ->orderByDesc('id')
                ->limit(1)])
            ->orderBy('meter_number')
            ->get()
            ->map(fn (Meter $m) => [
                'id' => $m->id,
                'label' => $m->meter_number.' — '.$m->premise->customer->full_name,
                'last_reading' => $m->meterReadings->first()?->current_reading ?? '0.00',
            ]);
        $meterId = filter_var($request->query('meter_id'), FILTER_VALIDATE_INT);
        $selectedMeter = $meterId === false ? null : $meters->firstWhere('id', $meterId);

        return Inertia::render('meter-readings/create', [
            'meters' => $meters,
            'selectedMeterId' => $selectedMeter['id'] ?? null,
            'success' => session('success'),
        ]);
    }

    public function edit(MeterReading $meterReading): Response|RedirectResponse
    {
        $meterReading->load('meter.premise.customer');

        return Inertia::render('meter-readings/edit', [
            'reading' => [
                'id' => $meterReading->id,
                'meter_id' => $meterReading->meter_id,
                'meter_label' => $meterReading->meter->meter_number.' — '.$meterReading->meter->premise->customer->full_name,
                'previous_reading' => $meterReading->previous_reading,
                'current_reading' => $meterReading->current_reading,
                'reading_date' => $meterReading->reading_date->toDateString(),
                'is_billed' => $this->meterReadingService->isBilled($meterReading),
            ],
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
