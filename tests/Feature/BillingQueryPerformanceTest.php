<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\BillingStatus;
use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Premise;
use App\Models\RateSchedule;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BillingQueryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_reading_list_and_payable_bills_use_a_constant_number_of_queries(): void
    {
        $this->actingAs(User::factory()->create());
        $this->assertBillingIndexesExist();
        $customerType = CustomerType::create(['name' => 'Residential']);
        $period = BillingPeriod::create([
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(),
        ]);
        $rateSchedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => now()->startOfYear()->toDateString(),
        ]);
        $status = BillingStatus::firstOrCreate(['name' => 'Unpaid']);

        $this->createMetersWithBills(2, 0, $customerType->id, $period, $rateSchedule->id, $status->id);
        $smallReadingListCount = $this->countQueries(fn () => $this->get(route('meter-readings.index'))->assertOk());
        $smallPayableBillsCount = $this->countQueries(fn () => app(PaymentService::class)->payableBills());

        $this->createMetersWithBills(8, 2, $customerType->id, $period, $rateSchedule->id, $status->id);
        $largeReadingListCount = $this->countQueries(fn () => $this->get(route('meter-readings.index'))->assertOk());
        $largePayableBillsCount = $this->countQueries(fn () => app(PaymentService::class)->payableBills());

        $this->assertSame($smallReadingListCount, $largeReadingListCount);
        $this->assertSame($smallPayableBillsCount, $largePayableBillsCount);
    }

    public function test_staff_dashboard_uses_a_constant_number_of_queries_for_bills_and_meters(): void
    {
        $staff = User::factory()->create();
        $this->actingAs($staff);
        $customerType = CustomerType::create(['name' => 'Residential']);
        $period = BillingPeriod::create([
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(),
        ]);
        $rateSchedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => now()->startOfYear()->toDateString(),
        ]);
        $status = BillingStatus::firstOrCreate(['name' => 'Unpaid']);

        $this->createMetersWithBills(2, 0, $customerType->id, $period, $rateSchedule->id, $status->id);
        $smallDashboardCount = $this->countQueries(fn () => app(DashboardService::class)->forStaff($staff));

        $this->createMetersWithBills(8, 2, $customerType->id, $period, $rateSchedule->id, $status->id);
        $largeDashboardCount = $this->countQueries(fn () => app(DashboardService::class)->forStaff($staff));

        $this->assertSame($smallDashboardCount, $largeDashboardCount);
    }

    private function createMetersWithBills(
        int $count,
        int $startingIndex,
        int $customerTypeId,
        BillingPeriod $period,
        int $rateScheduleId,
        int $billingStatusId,
    ): void {
        for ($index = $startingIndex; $index < $startingIndex + $count; $index++) {
            $customer = Customer::create([
                'account_number' => sprintf('ACC-%06d', $index + 1),
                'full_name' => 'Query Customer '.$index,
                'customer_type_id' => $customerTypeId,
            ]);
            $premise = Premise::create([
                'customer_id' => $customer->id,
                'street' => '1 Main Street',
                'barangay' => 'Central',
                'city' => 'Test City',
                'province' => 'Test Province',
            ]);
            $meter = Meter::create([
                'premise_id' => $premise->id,
                'meter_number' => sprintf('MTR-%07d', $index + 1),
                'installed_at' => now()->toDateString(),
                'is_active' => true,
            ]);

            $previous = null;
            foreach ([2, 1] as $daysAgo) {
                $reading = MeterReading::create([
                    'meter_id' => $meter->id,
                    'previous_reading' => $previous === null ? 0 : $previous->current_reading,
                    'current_reading' => $previous === null ? 100 : 200,
                    'consumption_kwh' => 100,
                    'reading_date' => now()->subDays($daysAgo)->toDateString(),
                ]);
                Bill::create([
                    'customer_id' => $customer->id,
                    'meter_reading_id' => $reading->id,
                    'premise_id' => $premise->id,
                    'billing_period_id' => $period->id,
                    'rate_schedule_id' => $rateScheduleId,
                    'previous_reading_id' => $previous?->id ?? $reading->id,
                    'current_reading_id' => $reading->id,
                    'billing_status_id' => $billingStatusId,
                    'issued_at' => now(),
                ])->billItems()->create([
                    'description' => 'Electricity usage',
                    'quantity' => 1,
                    'unit_price' => 100,
                    'amount' => 100,
                ]);

                $previous = $reading;
            }
        }
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $callback();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    private function assertBillingIndexesExist(): void
    {
        foreach ([
            ['bill_items', ['bill_id']],
            ['payments', ['bill_id']],
            ['payments', ['paid_at']],
            ['meter_readings', ['meter_id', 'reading_date']],
            ['bills', ['customer_id']],
            ['bills', ['billing_period_id']],
            ['bills', ['meter_reading_id']],
            ['bills', ['current_reading_id']],
            ['bills', ['previous_reading_id']],
            ['premises', ['customer_id']],
            ['meters', ['premise_id']],
            ['rate_tiers', ['rate_schedule_id']],
        ] as [$table, $columns]) {
            $this->assertTrue(Schema::hasIndex($table, $columns), $table.' index is missing for '.implode(', ', $columns));
        }
    }
}
