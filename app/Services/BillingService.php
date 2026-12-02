<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\BillingStatus;
use App\Models\MeterReading;
use App\Models\RateSchedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillingService
{
    public function generate(MeterReading $reading, BillingPeriod $period): Bill
    {
        return DB::transaction(function () use ($reading, $period): Bill {
            $reading = MeterReading::with('meter.premise.customer.customerType')
                ->lockForUpdate()
                ->find($reading->id);

            if (! $reading) {
                throw ValidationException::withMessages([
                    'meter_reading_id' => 'The selected meter reading does not exist.',
                ]);
            }

            $period = BillingPeriod::query()
                ->lockForUpdate()
                ->find($period->id);

            if (! $period) {
                throw ValidationException::withMessages([
                    'billing_period_id' => 'The selected billing period does not exist.',
                ]);
            }

            if (! $reading->meter || ! $reading->meter->is_active) {
                throw ValidationException::withMessages([
                    'meter_reading_id' => 'Select a reading from an active meter.',
                ]);
            }

            if (Bill::where('meter_reading_id', $reading->id)->exists()) {
                throw ValidationException::withMessages([
                    'meter_reading_id' => 'A bill has already been generated for this reading.',
                ]);
            }

            $date = $reading->reading_date->toDateString();
            if ($date < $period->period_start->toDateString() || $date > $period->period_end->toDateString()) {
                throw ValidationException::withMessages([
                    'meter_reading_id' => 'Select a reading whose date falls within the selected billing period.',
                ]);
            }

            $premise = $reading->meter->premise;
            $customer = $premise->customer;
            $schedule = $this->findRateSchedule($customer->customerType->name, $date);
            $previous = MeterReading::where('meter_id', $reading->meter_id)
                ->where(function ($query) use ($reading): void {
                    $query->where('reading_date', '<', $reading->reading_date)
                        ->orWhere(function ($query) use ($reading): void {
                            $query->where('reading_date', $reading->reading_date)
                                ->where('id', '<', $reading->id);
                        });
                })
                ->orderByDesc('reading_date')
                ->orderByDesc('id')
                ->first() ?? $reading;
            $items = $this->buildItems($schedule, (float) $reading->consumption_kwh);
            $status = BillingStatus::firstOrCreate(['name' => 'Unpaid']);

            $bill = Bill::create([
                'customer_id' => $customer->id,
                'meter_reading_id' => $reading->id,
                'premise_id' => $premise->id,
                'billing_period_id' => $period->id,
                'rate_schedule_id' => $schedule->id,
                'previous_reading_id' => $previous->id,
                'current_reading_id' => $reading->id,
                'billing_status_id' => $status->id,
                'issued_at' => now(),
            ]);

            $bill->billItems()->createMany($items);

            return $bill->load('billItems');
        });
    }

    public function recalculateForReading(MeterReading $reading): void
    {
        $bills = Bill::query()
            ->where('current_reading_id', $reading->id)
            ->with(['rateSchedule.rateTiers', 'billingPeriod'])
            ->lockForUpdate()
            ->get();

        foreach ($bills as $bill) {
            $items = $this->buildItems($bill->rateSchedule, (float) $reading->consumption_kwh);

            $bill->billItems()->where('description', '!=', 'Reconnection fee')->delete();
            $bill->billItems()->createMany($items);
            $bill->load(['billItems', 'payments', 'billingPeriod']);

            if ((int) round($bill->paid() * 100) > (int) round($bill->total() * 100)) {
                throw ValidationException::withMessages([
                    'current_reading' => 'This change would make the bill total lower than payments already recorded.',
                ]);
            }

            $bill->billing_status_id = BillingStatus::firstOrCreate(['name' => $bill->status()])->id;
            $bill->save();
        }
    }

    private function findRateSchedule(string $customerType, string $date): RateSchedule
    {
        $schedule = RateSchedule::where('customer_type', $customerType)
            ->whereDate('effective_from', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $date);
            })
            ->orderByDesc('effective_from')
            ->lockForUpdate()
            ->first();

        if (! $schedule) {
            throw ValidationException::withMessages([
                'meter_reading_id' => "No rate schedule is configured for {$customerType} on {$date}.",
            ]);
        }

        return $schedule;
    }

    /** Runs the consumption through each tier and returns one line item per tier used. */
    private function buildItems(RateSchedule $schedule, float $consumption): array
    {
        $items = [];
        $lower = 0.0;
        $tiers = $schedule->rateTiers()->orderBy('min_kwh')->get();

        if ($consumption > 0 && $tiers->isEmpty()) {
            throw ValidationException::withMessages([
                'meter_reading_id' => 'No rate tiers are configured for this rate schedule.',
            ]);
        }

        foreach ($tiers as $i => $tier) {
            $upper = $tier->max_kwh === null ? INF : (float) $tier->max_kwh;
            $kwh = max(0, min($consumption, $upper) - $lower);

            if ($kwh > 0) {
                $rate = (float) $tier->rate_per_kwh;
                $items[] = [
                    'description' => 'Tier '.($i + 1).': '.$tier->min_kwh.($tier->max_kwh === null ? '+' : '–'.$tier->max_kwh).' kWh',
                    'quantity' => round($kwh, 2),
                    'unit_price' => $rate,
                    'amount' => round($kwh * $rate, 2),
                ];
            }

            if ($upper === INF) {
                break;
            }
            $lower = $upper;
        }

        $lastTier = $tiers->last();
        if ($consumption > 0 && $lastTier && $lastTier->max_kwh !== null && $consumption > (float) $lastTier->max_kwh) {
            throw ValidationException::withMessages([
                'meter_reading_id' => 'The configured rate tiers do not cover this reading’s consumption.',
            ]);
        }

        return $items;
    }
}
