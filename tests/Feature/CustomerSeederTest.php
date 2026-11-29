<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Bill;
use App\Models\BillingStatus;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Premise;
use App\Models\RateSchedule;
use App\Models\RateTier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_seeder_creates_one_hundred_demo_readings_and_is_safe_to_rerun(): void
    {
        $seeder = new \Database\Seeders\CustomerSeeder;

        $seeder->run();
        $seeder->run();

        $this->assertSame(100, Customer::query()->count());
        $this->assertSame(
            100,
            Customer::query()->where('account_number', 'like', 'DEMO-CUST-%')->distinct('account_number')->count(),
        );
        $this->assertSame(3, Customer::query()->distinct('customer_type_id')->count());
        $phones = Customer::query()->pluck('phone')->all();
        $this->assertCount(100, array_unique($phones));
        $this->assertCount(100, array_filter($phones, fn (string $phone) => preg_match('/^09\d{9}$/', $phone) === 1));
        $this->assertSame(100, Premise::query()->count());
        $this->assertSame(100, Meter::query()->count());
        $this->assertSame(100, MeterReading::query()->count());
        $this->assertSame(100, MeterReading::query()->where('consumption_kwh', '>', 0)->count());
    }

    public function test_demo_billing_seeder_creates_repeat_safe_bills_and_full_payments(): void
    {
        $seeder = new \Database\Seeders\DemoBillingSeeder;

        $seeder->run(app(\App\Services\BillingService::class));
        $seeder->run(app(\App\Services\BillingService::class));

        $this->assertSame(100, Bill::query()->count());
        $this->assertSame(34, Payment::query()->count());
        $this->assertSame(34, Bill::query()->whereHas('billingStatus', fn ($query) => $query->where('name', 'Paid'))->count());
        $this->assertSame(0, Bill::query()->whereHas('billingStatus', fn ($query) => $query->where('name', 'Partially Paid'))->count());
        $this->assertSame(66, Bill::query()->whereHas('billingStatus', fn ($query) => $query->where('name', 'Unpaid'))->count());
    }

    public function test_default_database_seeder_creates_system_data_without_demo_billing_records(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(0, Premise::query()->count());
        $this->assertSame(0, Meter::query()->count());
        $this->assertSame(0, MeterReading::query()->count());
        $this->assertSame(0, Bill::query()->count());
        $this->assertSame(0, Payment::query()->count());
        $this->assertGreaterThan(0, CustomerType::query()->count());
        $this->assertGreaterThan(0, RateSchedule::query()->count());
        $this->assertGreaterThan(0, RateTier::query()->count());
        $this->assertGreaterThan(0, BillingStatus::query()->count());
        $this->assertGreaterThan(0, PaymentMethod::query()->count());
        $this->assertTrue(User::query()->where('role', User::ROLE_ADMIN)->exists());
    }
}
