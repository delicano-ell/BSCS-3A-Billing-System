<?php

namespace App\Services;

use App\Models\CustomerType;
use App\Models\RateSchedule;
use App\Support\DateLimits;
use App\Support\InputCleaner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BillingSetupService
{
    /**
     * @return array{customerTypes: Collection<int, array<string, mixed>>, rateSchedules: Collection<int, array<string, mixed>>}
     */
    public function pageData(): array
    {
        $rateSchedules = RateSchedule::query()
            ->with(['rateTiers' => fn ($query) => $query->orderBy('min_kwh')])
            ->withCount('bills')
            ->orderByDesc('effective_from')
            ->get();
        $rateScheduleCounts = $rateSchedules->countBy('customer_type');
        $today = today()->toDateString();
        $currentRateLabels = $rateSchedules
            ->filter(fn (RateSchedule $schedule): bool => $schedule->effective_from->toDateString() <= $today
                && ($schedule->effective_to === null || $schedule->effective_to->toDateString() >= $today))
            ->unique('customer_type')
            ->mapWithKeys(function (RateSchedule $schedule): array {
                $tiers = $schedule->rateTiers;

                if ($tiers->isEmpty()) {
                    return [$schedule->customer_type => null];
                }

                if ($tiers->count() === 1 && $tiers->first()->max_kwh === null) {
                    return [
                        $schedule->customer_type => '₱'.number_format((float) $tiers->first()->rate_per_kwh, 2, '.', '').'/kWh',
                    ];
                }

                return [$schedule->customer_type => 'Tiered rates'];
            });

        return [
            'customerTypes' => CustomerType::query()
                ->select(['id', 'name'])
                ->withCount('customers')
                ->orderBy('name')
                ->get()
                ->map(fn (CustomerType $customerType) => [
                    'id' => $customerType->id,
                    'name' => $customerType->name,
                    'customers_count' => $customerType->customers_count,
                    'rate_schedules_count' => (int) $rateScheduleCounts->get($customerType->name, 0),
                    'current_rate_label' => $currentRateLabels->get($customerType->name),
                ]),
            'rateSchedules' => $rateSchedules
                ->map(fn (RateSchedule $schedule) => [
                    'id' => $schedule->id,
                    'customer_type' => $schedule->customer_type,
                    'effective_from' => $schedule->effective_from->toDateString(),
                    'effective_to' => $schedule->effective_to?->toDateString(),
                    'bills_count' => $schedule->bills_count,
                    'flat_rate' => $schedule->rateTiers->count() === 1 && $schedule->rateTiers->first()->max_kwh === null
                        ? $schedule->rateTiers->first()->rate_per_kwh
                        : null,
                    'rateTiers' => $schedule->rateTiers->map(fn ($tier) => [
                        'min_kwh' => $tier->min_kwh,
                        'max_kwh' => $tier->max_kwh,
                        'rate_per_kwh' => $tier->rate_per_kwh,
                    ])->values(),
                ]),
        ];
    }

    public function createCustomerType(array $data): CustomerType
    {
        $data = $this->cleanCustomerTypeInput($data);
        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:30', 'regex:/^[\p{L} ]+$/u', Rule::unique('customer_types', 'name')],
        ])->validate();

        return CustomerType::create($validated);
    }

    public function updateCustomerType(CustomerType $customerType, array $data): void
    {
        $data = $this->cleanCustomerTypeInput($data);
        $validated = Validator::make($data, [
            'name' => [
                'required',
                'string',
                'max:30',
                'regex:/^[\p{L} ]+$/u',
                Rule::unique('customer_types', 'name')->ignore($customerType->id),
            ],
        ])->validate();

        DB::transaction(function () use ($customerType, $validated): void {
            $lockedType = CustomerType::query()
                ->lockForUpdate()
                ->findOrFail($customerType->id);
            $previousName = $lockedType->name;
            $lockedType->name = $validated['name'];
            $lockedType->save();

            if ($previousName !== $lockedType->name) {
                $schedules = RateSchedule::query()
                    ->where('customer_type', $previousName)
                    ->lockForUpdate()
                    ->get();

                foreach ($schedules as $schedule) {
                    $schedule->customer_type = $lockedType->name;
                    $schedule->save();
                }
            }
        });
    }

    public function deleteCustomerType(CustomerType $customerType): void
    {
        DB::transaction(function () use ($customerType): void {
            $lockedType = CustomerType::query()
                ->lockForUpdate()
                ->findOrFail($customerType->id);

            if (
                $lockedType->customers()->exists()
                || RateSchedule::query()->where('customer_type', $lockedType->name)->exists()
            ) {
                throw ValidationException::withMessages([
                    'customer_type_action' => 'This customer type is used by customers or rate schedules and cannot be deleted.',
                ]);
            }

            $lockedType->delete();
        });
    }

    public function createRateSchedule(array $data): void
    {
        $validated = $this->validateRateSchedule($data);

        DB::transaction(function () use ($validated): void {
            $schedule = RateSchedule::create([
                'customer_type' => $validated['customer_type'],
                'effective_from' => $validated['effective_from'],
            ]);

            $this->saveFlatRate($schedule, $validated['rate']);
            $this->syncScheduleWindows($validated['customer_type']);
        });
    }

    public function updateRateSchedule(RateSchedule $rateSchedule, array $data): bool
    {
        $validated = $this->validateRateSchedule($data, $rateSchedule);

        return DB::transaction(function () use ($rateSchedule, $validated): bool {
            $schedule = RateSchedule::query()
                ->lockForUpdate()
                ->findOrFail($rateSchedule->id);

            if ($schedule->bills()->exists()) {
                if ($validated['effective_from'] <= $schedule->effective_from->toDateString()) {
                    throw ValidationException::withMessages([
                        'effective_from' => 'A new rate version must start after the schedule already used by bills.',
                    ]);
                }

                $newSchedule = RateSchedule::create([
                    'customer_type' => $validated['customer_type'],
                    'effective_from' => $validated['effective_from'],
                ]);
                $this->saveFlatRate($newSchedule, $validated['rate']);
                $this->syncScheduleWindows($validated['customer_type']);

                return true;
            }

            $previousCustomerType = $schedule->customer_type;
            $schedule->customer_type = $validated['customer_type'];
            $schedule->effective_from = $validated['effective_from'];
            $schedule->save();

            $this->saveFlatRate($schedule, $validated['rate']);
            $this->syncScheduleWindows($previousCustomerType);

            if ($validated['customer_type'] !== $previousCustomerType) {
                $this->syncScheduleWindows($validated['customer_type']);
            }

            return false;
        });
    }

    public function deleteRateSchedule(RateSchedule $rateSchedule): void
    {
        DB::transaction(function () use ($rateSchedule): void {
            $schedule = RateSchedule::query()
                ->lockForUpdate()
                ->findOrFail($rateSchedule->id);
            $this->ensureScheduleIsUnused($schedule);

            $customerType = $schedule->customer_type;
            $schedule->rateTiers()->delete();
            $schedule->delete();

            $this->syncScheduleWindows($customerType);
        });
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validateRateSchedule(array $data, ?RateSchedule $except = null): array
    {
        foreach (['customer_type'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = InputCleaner::text($data[$field]);
            }
        }
        foreach (['effective_from', 'rate'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = InputCleaner::collapseWhitespace($data[$field]);
            }
        }

        $validated = Validator::make($data, [
            'customer_type' => ['required', 'string', Rule::exists('customer_types', 'name')],
            'effective_from' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:today',
                'before_or_equal:'.DateLimits::endOfNextMonth(),
            ],
            'rate' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:999999.9999'],
        ], [
            'effective_from.after_or_equal' => 'The effective date cannot be before today.',
            'effective_from.before_or_equal' => 'The effective date cannot be later than the end of next month.',
        ])->validate();

        $duplicateSchedule = RateSchedule::query()
            ->where('customer_type', $validated['customer_type'])
            ->whereDate('effective_from', $validated['effective_from'])
            ->when($except, fn ($query) => $query->where('id', '!=', $except->id))
            ->exists();

        if ($duplicateSchedule) {
            throw ValidationException::withMessages([
                'effective_from' => 'A rate schedule already exists for this customer type and date.',
            ]);
        }

        return $validated;
    }

    private function saveFlatRate(RateSchedule $schedule, string $rate): void
    {
        $schedule->rateTiers()->delete();
        $schedule->rateTiers()->create([
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => $rate,
        ]);
    }

    private function syncScheduleWindows(string $customerType): void
    {
        $schedules = RateSchedule::query()
            ->where('customer_type', $customerType)
            ->orderBy('effective_from')
            ->lockForUpdate()
            ->get();

        foreach ($schedules as $index => $schedule) {
            $nextSchedule = $schedules->get($index + 1);
            $effectiveTo = $nextSchedule
                ? $nextSchedule->effective_from->copy()->subDay()->toDateString()
                : null;

            if ($schedule->effective_to?->toDateString() !== $effectiveTo) {
                $schedule->effective_to = $effectiveTo;
                $schedule->save();
            }
        }
    }

    private function ensureScheduleIsUnused(RateSchedule $schedule): void
    {
        if ($schedule->bills()->exists()) {
            throw ValidationException::withMessages([
                'rate_schedule' => 'This rate schedule is used by existing bills and cannot be deleted.',
            ]);
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function cleanCustomerTypeInput(array $data): array
    {
        if (array_key_exists('name', $data)) {
            $data['name'] = InputCleaner::text($data['name']);
        }

        return $data;
    }
}
