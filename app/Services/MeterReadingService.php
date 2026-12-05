<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\MeterReadingTask;
use App\Rules\MeterReadingRules;
use App\Support\DateLimits;
use App\Support\InputCleaner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MeterReadingService
{
    public function __construct(private readonly BillingService $billingService) {}

    /**
     * @return array{readings: LengthAwarePaginator, pendingReadings: array<int, array{id: int, meter_id: int, meter_number: string, customer_name: string, reading_month: string}>, search: string, status: string, stats: array{totalKwh: float|int, unbilledCount: int, billedCount: int}}
     */
    public function list(mixed $search = null, mixed $status = 'all'): array
    {
        $term = $this->cleanSearch($search);
        $status = $this->cleanStatus($status);
        $readings = $this->readingsQuery($term, $status)
            ->paginate($this->itemsPerPage())
            ->withQueryString();
        $pageFlags = $this->pageFlags($readings->getCollection());

        return [
            'readings' => $readings->through(fn (MeterReading $reading): array => $reading->toListItem(
                in_array($reading->id, $pageFlags['billed_reading_ids'], true),
                in_array($reading->meter->id, $pageFlags['disconnected_meter_ids'], true),
            )),
            'pendingReadings' => MeterReadingTask::query()
                ->whereNull('completed_reading_id')
                ->with('meter.premise.customer')
                ->orderBy('reading_month')
                ->orderBy('id')
                ->get()
                ->map(fn (MeterReadingTask $task): array => [
                    'id' => $task->id,
                    'meter_id' => $task->meter_id,
                    'meter_number' => $task->meter->meter_number,
                    'customer_name' => $task->meter->premise->customer->full_name,
                    'reading_month' => $task->reading_month->format('F Y'),
                ])
                ->all(),
            'search' => $term,
            'status' => $status,
            'stats' => [
                'totalKwh' => MeterReading::query()->sum('consumption_kwh') ?? 0,
                'unbilledCount' => MeterReading::query()
                    ->whereNotIn('meter_readings.id', $this->billedReadingIds())
                    ->count(),
                'billedCount' => MeterReading::query()
                    ->whereIn('meter_readings.id', $this->billedReadingIds())
                    ->count(),
            ],
        ];
    }

    public function writeCsv(mixed $search = null, mixed $status = 'all'): void
    {
        $stream = fopen('php://output', 'wb');

        if ($stream === false) {
            throw new RuntimeException('Unable to open the CSV output stream.');
        }

        try {
            $this->writeCsvRow($stream, ['Date', 'Meter', 'Customer', 'Previous', 'Current', 'kWh used', 'Status']);

            $this->readingsQuery($this->cleanSearch($search), $this->cleanStatus($status))
                ->chunk(500, function (Collection $readings) use ($stream): void {
                    $billedReadingIds = $this->billedReadingIdsFor($readings);

                    foreach ($readings as $reading) {
                        $this->writeCsvRow($stream, [
                            $reading->reading_date->toDateString(),
                            $reading->meter->meter_number,
                            $reading->meter->premise->customer->full_name,
                            $reading->previous_reading,
                            $reading->current_reading,
                            $reading->consumption_kwh,
                            in_array($reading->id, $billedReadingIds, true) ? 'Billed' : 'Unbilled',
                        ]);
                    }
                });
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return array{meters: array<int, array{id: int, label: string, last_reading: mixed, installed_at: string, has_readings: bool, first_reading_date: string|null}>, selectedMeterId: int|null, selectedTaskId: int|null}
     */
    public function createFormData(mixed $meterId, mixed $taskId = null): array
    {
        $meters = Meter::query()
            ->where('is_active', true)
            ->with('premise.customer')
            ->with(['meterReadings' => fn ($query) => $query
                ->orderByDesc('reading_date')
                ->orderByDesc('id')
                ->limit(1)])
            ->orderBy('meter_number')
            ->get()
            ->map(function (Meter $meter): array {
                $installedAt = $meter->installed_at->toDateString();
                $hasReadings = $meter->meterReadings->isNotEmpty();

                return [
                    'id' => $meter->id,
                    'label' => $meter->meter_number.' — '.$meter->premise->customer->full_name,
                    'last_reading' => $meter->meterReadings->first()?->current_reading ?? '0.00',
                    'installed_at' => $installedAt,
                    'has_readings' => $hasReadings,
                    'first_reading_date' => ! $hasReadings && $installedAt >= now()->toDateString()
                        ? $installedAt
                        : null,
                ];
            })
            ->all();

        $cleanMeterId = filter_var(InputCleaner::collapseWhitespace($meterId), FILTER_VALIDATE_INT);
        $selectedMeter = $cleanMeterId === false
            ? null
            : collect($meters)->firstWhere('id', $cleanMeterId);
        $cleanTaskId = filter_var(InputCleaner::collapseWhitespace($taskId), FILTER_VALIDATE_INT);
        $selectedTask = $cleanTaskId === false || $selectedMeter === null
            ? null
            : MeterReadingTask::query()
                ->whereNull('completed_reading_id')
                ->where('meter_id', $selectedMeter['id'])
                ->find($cleanTaskId);

        return [
            'meters' => $meters,
            'selectedMeterId' => $selectedMeter['id'] ?? null,
            'selectedTaskId' => $selectedTask?->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function editData(MeterReading $meterReading): array
    {
        $meterReading->load('meter.premise.customer');

        return [
            'id' => $meterReading->id,
            'meter_id' => $meterReading->meter_id,
            'meter_label' => $meterReading->meter->meter_number.' — '.$meterReading->meter->premise->customer->full_name,
            'previous_reading' => $meterReading->previous_reading,
            'current_reading' => $meterReading->current_reading,
            'reading_date' => $meterReading->reading_date->toDateString(),
            'is_billed' => $this->isBilled($meterReading),
        ];
    }

    public function record(array $data): MeterReading
    {
        $data = $this->cleanInput($data);
        $validated = Validator::make($data, MeterReadingRules::create(), MeterReadingRules::messages())->validate();

        return DB::transaction(function () use ($validated): MeterReading {
            $meter = Meter::query()->lockForUpdate()->findOrFail($validated['meter_id']);
            $task = null;
            if (isset($validated['task_id'])) {
                $task = MeterReadingTask::query()->lockForUpdate()->find($validated['task_id']);

                if (
                    $task === null
                    || $task->meter_id !== $meter->id
                    || $task->completed_reading_id !== null
                ) {
                    throw ValidationException::withMessages([
                        'task_id' => 'This pending reading task is no longer available for the selected meter.',
                    ]);
                }
            }

            $latestReading = $meter->meterReadings()
                ->orderByDesc('reading_date')
                ->orderByDesc('id')
                ->first();
            $readingDate = Carbon::parse($validated['reading_date'])->toDateString();

            $installationDate = $meter->installed_at->toDateString();
            $requiresInstallationDate = $latestReading === null && $installationDate >= now()->toDateString();

            if ($requiresInstallationDate && $readingDate !== $installationDate) {
                throw ValidationException::withMessages([
                    'reading_date' => 'The first reading date must match the meter installation date ('
                        .$installationDate.').',
                ]);
            }

            if (! $requiresInstallationDate) {
                Validator::make(['reading_date' => $readingDate], [
                    'reading_date' => [
                        'required',
                        'date_format:Y-m-d',
                        'after_or_equal:today',
                        'before_or_equal:'.DateLimits::endOfNextMonth(),
                    ],
                ], MeterReadingRules::messages())->validate();
            }

            if ($latestReading !== null && $readingDate < $latestReading->reading_date->toDateString()) {
                throw ValidationException::withMessages([
                    'reading_date' => 'The reading date cannot be earlier than the meter’s latest reading date ('
                        .$latestReading->reading_date->toDateString().').',
                ]);
            }

            $previousCents = $latestReading
                ? $this->readingInCents($latestReading->current_reading)
                : 0;
            $currentCents = $this->readingInCents((string) $validated['current_reading']);

            if ($currentCents < $previousCents) {
                throw ValidationException::withMessages([
                    'current_reading' => 'Current reading cannot be lower than the previous reading ('
                        .$this->readingFromCents($previousCents).').',
                ]);
            }

            $reading = $meter->meterReadings()->create([
                'previous_reading' => $this->readingFromCents($previousCents),
                'current_reading' => $validated['current_reading'],
                'consumption_kwh' => $this->readingFromCents($currentCents - $previousCents),
                'reading_date' => $readingDate,
            ]);

            $task ??= MeterReadingTask::query()
                ->where('meter_id', $meter->id)
                ->where('reading_month', Carbon::parse($readingDate)->startOfMonth()->toDateString())
                ->whereNull('completed_reading_id')
                ->lockForUpdate()
                ->first();

            $task?->update(['completed_reading_id' => $reading->id]);

            return $reading;
        });
    }

    public function update(MeterReading $meterReading, array $data): void
    {
        $data = $this->cleanInput($data);
        $validated = Validator::make($data, MeterReadingRules::update(), MeterReadingRules::messages())->validate();

        DB::transaction(function () use ($meterReading, $validated): void {
            Meter::query()->lockForUpdate()->findOrFail($meterReading->meter_id);
            $meterReading = MeterReading::query()->lockForUpdate()->findOrFail($meterReading->id);
            $currentDate = $meterReading->reading_date->toDateString();
            $readingDate = $validated['reading_date'] ?? $currentDate;
            $dateChanged = $readingDate !== $currentDate;

            if ($dateChanged) {
                if ($this->isBilled($meterReading)) {
                    throw ValidationException::withMessages([
                        'reading_date' => 'The reading date cannot be changed after it is linked to a bill.',
                    ]);
                }

                Validator::make(['reading_date' => $readingDate], [
                    'reading_date' => [
                        'required',
                        'date_format:Y-m-d',
                        'after_or_equal:today',
                        'before_or_equal:'.DateLimits::endOfNextMonth(),
                    ],
                ], MeterReadingRules::messages())->validate();

                $this->ensureDateStaysInSequence($meterReading, $readingDate);
            }

            $previousCents = $this->readingInCents($meterReading->previous_reading);
            $currentCents = $this->readingInCents((string) $validated['current_reading']);

            if ($currentCents < $previousCents) {
                throw ValidationException::withMessages([
                    'current_reading' => 'Current reading cannot be lower than the previous reading ('
                        .$this->readingFromCents($previousCents).').',
                ]);
            }

            $hasLaterReading = MeterReading::query()
                ->where('meter_id', $meterReading->meter_id)
                ->where(function ($query) use ($meterReading): void {
                    $query->whereDate('reading_date', '>', $meterReading->reading_date->toDateString())
                        ->orWhere(function ($query) use ($meterReading): void {
                            $query->whereDate('reading_date', $meterReading->reading_date->toDateString())
                                ->where('id', '>', $meterReading->id);
                        });
                })
                ->exists();

            if (
                $hasLaterReading
                && $currentCents !== $this->readingInCents($meterReading->current_reading)
            ) {
                throw ValidationException::withMessages([
                    'current_reading' => 'Current reading cannot be changed because the next reading depends on it.',
                ]);
            }

            $meterReading->update([
                'current_reading' => $validated['current_reading'],
                'consumption_kwh' => $this->readingFromCents($currentCents - $previousCents),
                'reading_date' => $readingDate,
            ]);

            $this->billingService->recalculateForReading($meterReading);
        });
    }

    public function delete(MeterReading $meterReading): void
    {
        DB::transaction(function () use ($meterReading): void {
            $meterReading = MeterReading::query()->lockForUpdate()->findOrFail($meterReading->id);

            if ($this->isBilled($meterReading)) {
                throw ValidationException::withMessages([
                    'reading' => 'This reading is already used by a bill and cannot be deleted.',
                ]);
            }

            $meterReading->delete();
        });
    }

    public function isBilled(MeterReading $meterReading): bool
    {
        return Bill::query()
            ->where('meter_reading_id', $meterReading->id)
            ->orWhere('previous_reading_id', $meterReading->id)
            ->orWhere('current_reading_id', $meterReading->id)
            ->exists();
    }

    public function itemsPerPage(): int
    {
        return (int) config('billing.meter_readings_per_page');
    }

    /**
     * @return array{billed_reading_ids: list<int>, disconnected_meter_ids: list<int>}
     */
    public function pageFlags(Collection $readings): array
    {
        $billedReadingIds = $this->billedReadingIdsFor($readings);

        $meterIds = $readings->pluck('meter_id')->unique()->values();
        $meterBills = Bill::query()
            ->whereHas('currentReading', fn ($query) => $query->whereIn('meter_id', $meterIds))
            ->with(['currentReading', 'billingPeriod', 'billItems', 'payments'])
            ->get();

        return [
            'billed_reading_ids' => $billedReadingIds,
            'disconnected_meter_ids' => Meter::disconnectedIdsFromBills($meterBills),
        ];
    }

    private function readingsQuery(string $search, string $status): Builder
    {
        return MeterReading::query()
            ->with('meter.premise.customer')
            ->search($search)
            ->when($status === 'billed', fn (Builder $query) => $query
                ->whereIn('meter_readings.id', $this->billedReadingIds()))
            ->when($status === 'unbilled', fn (Builder $query) => $query
                ->whereNotIn('meter_readings.id', $this->billedReadingIds()))
            ->orderByDesc('reading_date')
            ->orderByDesc('id');
    }

    private function billedReadingIds(): QueryBuilder
    {
        return DB::table('bills')
            ->select('meter_reading_id')
            ->whereNotNull('meter_reading_id')
            ->union(
                DB::table('bills')
                    ->select('previous_reading_id')
                    ->whereNotNull('previous_reading_id'),
            )
            ->union(
                DB::table('bills')
                    ->select('current_reading_id')
                    ->whereNotNull('current_reading_id'),
            );
    }

    /**
     * @return list<int>
     */
    private function billedReadingIdsFor(Collection $readings): array
    {
        $readingIds = $readings->modelKeys();

        return Bill::query()
            ->whereIn('meter_reading_id', $readingIds)
            ->orWhereIn('previous_reading_id', $readingIds)
            ->orWhereIn('current_reading_id', $readingIds)
            ->get(['meter_reading_id', 'previous_reading_id', 'current_reading_id'])
            ->flatMap(fn (Bill $bill) => [
                $bill->meter_reading_id,
                $bill->previous_reading_id,
                $bill->current_reading_id,
            ])
            ->filter(fn ($id): bool => $id !== null)
            ->unique()
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    private function readingInCents(string $reading): int
    {
        if (preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $reading) !== 1) {
            throw ValidationException::withMessages([
                'current_reading' => ['The current reading must be a non-negative number with at most 2 decimal places.'],
            ]);
        }

        [$whole, $fraction] = array_pad(explode('.', $reading, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function cleanInput(array $data): array
    {
        foreach (['meter_id', 'task_id', 'current_reading', 'reading_date'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = InputCleaner::collapseWhitespace($data[$field]);
            }
        }

        return $data;
    }

    private function readingFromCents(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function ensureDateStaysInSequence(MeterReading $meterReading, string $readingDate): void
    {
        $originalDate = $meterReading->reading_date->toDateString();
        $previousReading = MeterReading::query()
            ->where('meter_id', $meterReading->meter_id)
            ->where(fn ($query) => $query
                ->whereDate('reading_date', '<', $originalDate)
                ->orWhere(fn ($query) => $query
                    ->whereDate('reading_date', $originalDate)
                    ->where('id', '<', $meterReading->id)))
            ->orderByDesc('reading_date')
            ->orderByDesc('id')
            ->first();
        $nextReading = MeterReading::query()
            ->where('meter_id', $meterReading->meter_id)
            ->where(fn ($query) => $query
                ->whereDate('reading_date', '>', $originalDate)
                ->orWhere(fn ($query) => $query
                    ->whereDate('reading_date', $originalDate)
                    ->where('id', '>', $meterReading->id)))
            ->orderBy('reading_date')
            ->orderBy('id')
            ->first();

        if ($previousReading !== null && $readingDate < $previousReading->reading_date->toDateString()) {
            throw ValidationException::withMessages([
                'reading_date' => 'The reading date cannot be earlier than the previous meter reading date ('
                    .$previousReading->reading_date->toDateString().').',
            ]);
        }

        if ($nextReading !== null && $readingDate > $nextReading->reading_date->toDateString()) {
            throw ValidationException::withMessages([
                'reading_date' => 'The reading date cannot be later than the next meter reading date ('
                    .$nextReading->reading_date->toDateString().').',
            ]);
        }
    }

    private function cleanSearch(mixed $search): string
    {
        if (! is_string($search)) {
            return '';
        }

        return mb_substr(InputCleaner::text($search), 0, 100);
    }

    private function cleanStatus(mixed $status): string
    {
        return is_string($status) && in_array($status, ['unbilled', 'billed'], true)
            ? $status
            : 'all';
    }

    /**
     * @param  resource  $stream
     * @param  array<int, string|int|float|null>  $row
     */
    private function writeCsvRow($stream, array $row): void
    {
        if (fputcsv($stream, $row, ',', '"', '') === false) {
            throw new RuntimeException('Unable to write a meter readings CSV row.');
        }
    }
}
