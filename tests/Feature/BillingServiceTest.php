<?php

namespace Tests\Feature;

use App\Models\BillingPeriod;
use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Premise;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BillingServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $fixtureSequence = 0;

    public function test_it_rejects_an_inactive_meter_reading(): void
    {
        [$reading, $period] = $this->createReadingAndPeriod();
        $reading->meter->update(['is_active' => false]);

        try {
            app(BillingService::class)->generate($reading, $period);
            $this->fail('A reading for an inactive meter should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('meter_reading_id', $exception->errors());
        }
    }

    public function test_it_rejects_a_missing_reading_or_period(): void
    {
        [$reading, $period] = $this->createReadingAndPeriod();
        $reading->delete();

        try {
            app(BillingService::class)->generate($reading, $period);
            $this->fail('A missing reading should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('meter_reading_id', $exception->errors());
        }

        [$reading, $period] = $this->createReadingAndPeriod();
        $period->delete();

        try {
            app(BillingService::class)->generate($reading, $period);
            $this->fail('A missing billing period should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('billing_period_id', $exception->errors());
        }
    }

    private function createReadingAndPeriod(): array
    {
        $sequence = ++$this->fixtureSequence;
        $customerType = CustomerType::create(['name' => 'Residential']);
        $customer = Customer::create([
            'account_number' => sprintf('ACC-%06d', $sequence),
            'full_name' => 'Billing Service Customer',
            'customer_type_id' => $customerType->id,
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
            'meter_number' => sprintf('MTR-%07d', $sequence),
            'installed_at' => now()->toDateString(),
            'is_active' => true,
        ]);
        $reading = MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 0,
            'current_reading' => 10,
            'consumption_kwh' => 10,
            'reading_date' => now()->toDateString(),
        ]);
        $period = BillingPeriod::create([
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(),
        ]);

        return [$reading, $period];
    }
}
