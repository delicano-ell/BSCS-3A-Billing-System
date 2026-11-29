<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillingPeriod;
use App\Models\BillingStatus;
use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Premise;
use App\Models\RateSchedule;
use App\Models\RateTier;
use App\Models\User;
use Database\Seeders\BillingStatusSeeder;
use Database\Seeders\CustomerTypeSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RateScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BillingClearDataCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_cleanup_removes_billing_data_and_preserves_system_data_and_periods(): void
    {
        $this->createBillingData();

        $this->artisan('billing:clear-data')
            ->expectsOutput('payments: 1')
            ->expectsOutput('bill_items: 1')
            ->expectsOutput('bills: 1')
            ->expectsOutput('meter_readings: 1')
            ->expectsOutput('meters: 1')
            ->expectsOutput('premises: 1')
            ->expectsOutput('customers: 1')
            ->expectsQuestion('Type DELETE to continue', 'DELETE')
            ->expectsOutput('Final row counts:')
            ->assertExitCode(0);

        foreach (['payments', 'bill_items', 'bills', 'meter_readings', 'meters', 'premises', 'customers'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }

        $this->assertDatabaseCount('billing_periods', 1);
        $this->assertDatabaseCount('users', 1);
        $this->assertGreaterThan(0, CustomerType::query()->count());
        $this->assertGreaterThan(0, RateSchedule::query()->count());
        $this->assertGreaterThan(0, RateTier::query()->count());
        $this->assertGreaterThan(0, PaymentMethod::query()->count());
        $this->assertGreaterThan(0, BillingStatus::query()->count());

        $customer = Customer::create([
            'account_number' => 'ACC-AFTER-CLEAR',
            'full_name' => 'After Clear',
            'customer_type_id' => CustomerType::query()->firstOrFail()->id,
        ]);
        $this->assertSame(1, $customer->id);
    }

    public function test_cleanup_with_any_other_confirmation_leaves_all_data_unchanged(): void
    {
        $this->createBillingData();

        $counts = $this->billingCounts();

        $this->artisan('billing:clear-data')
            ->expectsQuestion('Type DELETE to continue', 'delete')
            ->expectsOutput('Aborted. No data was changed.')
            ->assertExitCode(0);

        $this->assertSame($counts, $this->billingCounts());
    }

    public function test_periods_option_also_removes_billing_periods(): void
    {
        $this->createBillingData();

        $this->artisan('billing:clear-data --periods')
            ->expectsQuestion('Type DELETE to continue', 'DELETE')
            ->expectsOutput('billing_periods: 1')
            ->expectsOutput('Final row counts:')
            ->assertExitCode(0);

        $this->assertDatabaseCount('billing_periods', 0);
        $this->assertDatabaseCount('bills', 0);
    }

    public function test_command_refuses_to_run_in_production(): void
    {
        $this->createBillingData();
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->artisan('billing:clear-data')
            ->expectsOutput('This command cannot be run in production.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    private function createBillingData(): void
    {
        $this->seed([
            CustomerTypeSeeder::class,
            BillingStatusSeeder::class,
            PaymentMethodSeeder::class,
            RateScheduleSeeder::class,
        ]);

        $user = User::factory()->create();
        $customerType = CustomerType::query()->firstOrFail();
        $customer = Customer::factory()->create(['customer_type_id' => $customerType->id]);
        $premise = Premise::create([
            'customer_id' => $customer->id,
            'street' => '1 Test Street',
            'barangay' => 'Test Barangay',
            'city' => 'Test City',
            'province' => 'Test Province',
        ]);
        $meter = Meter::create([
            'premise_id' => $premise->id,
            'meter_number' => 'MTR-TEST-1',
            'installed_at' => '2026-01-01',
            'is_active' => true,
        ]);
        $reading = MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 0,
            'current_reading' => 10,
            'consumption_kwh' => 10,
            'reading_date' => '2026-01-31',
        ]);
        $period = BillingPeriod::create([
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'due_date' => '2026-02-14',
        ]);
        $bill = Bill::create([
            'customer_id' => $customer->id,
            'meter_reading_id' => $reading->id,
            'premise_id' => $premise->id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => RateSchedule::query()->firstOrFail()->id,
            'previous_reading_id' => $reading->id,
            'current_reading_id' => $reading->id,
            'billing_status_id' => BillingStatus::query()->firstOrFail()->id,
            'issued_at' => '2026-02-01',
        ]);

        BillItem::create([
            'bill_id' => $bill->id,
            'description' => 'Test charge',
            'quantity' => 10,
            'unit_price' => 1,
            'amount' => 10,
        ]);
        Payment::create([
            'bill_id' => $bill->id,
            'payment_method_id' => PaymentMethod::query()->firstOrFail()->id,
            'amount' => 10,
            'amount_tendered' => 10,
            'change_amount' => 0,
            'reference_no' => 'PAY-TEST-1',
            'paid_at' => '2026-02-02',
            'received_by' => $user->id,
        ]);
    }

    private function billingCounts(): array
    {
        return collect([
            'payments',
            'bill_items',
            'bills',
            'meter_readings',
            'meters',
            'premises',
            'customers',
            'billing_periods',
        ])->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])
            ->all();
    }
}
