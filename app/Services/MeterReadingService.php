<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Rules\MeterReadingRules;
use App\Support\InputCleaner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MeterReadingService
{
    public function __construct(private readonly BillingService $billingService) {}

    public function record(array $data): MeterReading
    {
        $data = $this->cleanInput($data);
        $validated = Validator::make($data, MeterReadingRules::create(), MeterReadingRules::messages())->validate();

        return DB::transaction(function () use ($validated): MeterReading {
            $meter = Meter::query()->lockForUpdate()->findOrFail($validated['meter_id']);
            $latestReading = $meter->meterReadings()
                ->orderByDesc('reading_date')
                ->orderByDesc('id')
                ->first();
            $readingDate = Carbon::parse($validated['reading_date'])->toDateString();

            if ($latestReading && $readingDate < $latestReading->reading_date->toDateString()) {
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

            return $meter->meterReadings()->create([
                'previous_reading' => $this->readingFromCents($previousCents),
                'current_reading' => $validated['current_reading'],
                'consumption_kwh' => $this->readingFromCents($currentCents - $previousCents),
                'reading_date' => $readingDate,
            ]);
        });
    }

    public function update(MeterReading $meterReading, array $data): void
    {
        $data = $this->cleanInput($data);
        $validated = Validator::make($data, MeterReadingRules::update(), MeterReadingRules::messages())->validate();

        DB::transaction(function () use ($meterReading, $validated): void {
            Meter::query()->lockForUpdate()->findOrFail($meterReading->meter_id);
            $meterReading = MeterReading::query()->lockForUpdate()->findOrFail($meterReading->id);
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
        $readingIds = $readings->modelKeys();
        $billedReadingIds = Bill::query()
            ->whereIn('meter_reading_id', $readingIds)
            ->orWhereIn('previous_reading_id', $readingIds)
            ->orWhereIn('current_reading_id', $readingIds)
            ->get(['meter_reading_id', 'previous_reading_id', 'current_reading_id'])
            ->flatMap(fn (Bill $bill) => [
                $bill->meter_reading_id,
                $bill->previous_reading_id,
                $bill->current_reading_id,
            ])
            ->unique()
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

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
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function cleanInput(array $data): array
    {
        foreach (['meter_id', 'current_reading', 'reading_date'] as $field) {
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
}
