<?php

namespace Database\Seeders;

use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\BillingStatus;
use App\Models\MeterReading;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoBillingSeeder extends Seeder
{
    public function run(BillingService $billingService): void
    {
        $this->call([
            CustomerSeeder::class,
            BillingStatusSeeder::class,
            PaymentMethodSeeder::class,
            RateScheduleSeeder::class,
        ]);

        $readings = MeterReading::query()
            ->whereHas('meter', fn ($query) => $query->where('meter_number', 'like', 'DEMO-MTR-%'))
            ->with('meter.premise.customer')
            ->orderBy('reading_date')
            ->orderBy('id')
            ->get();

        if ($readings->isEmpty()) {
            return;
        }

        $periodStart = $readings->first()->reading_date->toDateString();
        $periodEnd = $readings->last()->reading_date->toDateString();
        $dueDate = $readings->last()->reading_date->copy()->addDays(14)->toDateString();

        $period = BillingPeriod::query()->firstOrCreate([
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'due_date' => $dueDate,
        ]);

        $paymentMethodId = PaymentMethod::query()->where('name', 'Cash')->value('id');
        $cashier = User::query()->first();

        if ($cashier === null) {
            $cashier = User::create([
                'name' => 'Demo Cashier',
                'email' => 'demo-cashier@example.test',
                'password' => Hash::make(Str::random(40)),
            ]);
        }

        foreach ($readings as $index => $reading) {
            $bill = Bill::query()->where('meter_reading_id', $reading->id)->first();

            if ($bill && $bill->billing_period_id !== $period->id) {
                continue;
            }

            $bill ??= $billingService->generate($reading, $period);
            $bill->load(['billItems', 'payments', 'billingPeriod']);

            $paymentType = $index % 3;
            $totalCents = (int) round($bill->balance() * 100);
            $paymentCents = $paymentType === 0 ? $totalCents : 0;

            if ($paymentCents > 0 && $paymentMethodId !== null) {
                $reference = 'PAY-'.now()->format('Ymd').'-'.str_pad((string) ($index + 1), 6, '0', STR_PAD_LEFT);
                $payment = Payment::query()->firstOrCreate(
                    ['reference_no' => $reference],
                    [
                        'bill_id' => $bill->id,
                        'payment_method_id' => $paymentMethodId,
                        'amount' => number_format($paymentCents / 100, 2, '.', ''),
                        'amount_tendered' => number_format($paymentCents / 100, 2, '.', ''),
                        'change_amount' => '0.00',
                        'paid_at' => now(),
                    ],
                );
                if ($payment->wasRecentlyCreated) {
                    $payment->received_by = $cashier->id;
                    $payment->save();
                }
            }

            $bill->load(['billItems', 'payments', 'billingPeriod']);
            $bill->billing_status_id = BillingStatus::firstOrCreate(['name' => $bill->status()])->id;
            $bill->save();
        }
    }
}
