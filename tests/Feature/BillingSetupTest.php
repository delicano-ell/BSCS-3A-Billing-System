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
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_and_add_customer_types(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->get(route('billing-setup.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('billing-setup/index')
                ->where('customerTypes', [])
            );

        $this->post(route('billing-setup.store'), ['name' => 'Residential'])
            ->assertRedirect(route('billing-setup.index'));

        $this->assertDatabaseHas('customer_types', ['name' => 'Residential']);
    }

    public function test_customer_type_names_must_be_unique(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        CustomerType::create(['name' => 'Residential']);

        $this->from(route('billing-setup.index'))
            ->post(route('billing-setup.store'), ['name' => 'Residential'])
            ->assertRedirect(route('billing-setup.index'))
            ->assertSessionHasErrors('name');

        $this->assertSame(1, CustomerType::query()->count());
    }

    public function test_customer_type_names_only_allow_letters_and_spaces_up_to_30_characters(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach (['Residential2', 'Commercial!', str_repeat('A', 31)] as $name) {
            $this->from(route('billing-setup.index'))
                ->post(route('billing-setup.store'), ['name' => $name])
                ->assertRedirect(route('billing-setup.index'))
                ->assertSessionHasErrors('name');
        }

        $maxLengthName = str_repeat('A', 30);
        $this->post(route('billing-setup.store'), ['name' => $maxLengthName])
            ->assertRedirect(route('billing-setup.index'))
            ->assertSessionHasNoErrors();

        $customerType = CustomerType::create(['name' => 'Residential']);
        foreach (['Industrial2', str_repeat('B', 31)] as $name) {
            $this->from(route('billing-setup.index'))
                ->put(route('billing-setup.customer-types.update', $customerType), ['name' => $name])
                ->assertRedirect(route('billing-setup.index'))
                ->assertSessionHasErrors('name');
        }

        $this->assertDatabaseHas('customer_types', ['id' => $customerType->id, 'name' => 'Residential']);
        $this->assertDatabaseHas('customer_types', ['name' => $maxLengthName]);
        $this->assertSame(2, CustomerType::query()->count());
    }

    public function test_admin_can_rename_a_customer_type_and_keep_its_existing_records(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customerType = CustomerType::create(['name' => 'Residential']);
        $customer = Customer::create([
            'account_number' => 'ACC-000001',
            'full_name' => 'Test Customer',
            'customer_type_id' => $customerType->id,
        ]);
        $schedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => '2026-01-01',
        ]);

        $this->put(route('billing-setup.customer-types.update', $customerType), [
            'name' => 'Home',
        ])->assertRedirect(route('billing-setup.index'));

        $this->assertDatabaseHas('customer_types', ['id' => $customerType->id, 'name' => 'Home']);
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'customer_type_id' => $customerType->id]);
        $this->assertDatabaseHas('rate_schedules', ['id' => $schedule->id, 'customer_type' => 'Home']);
    }

    public function test_admin_can_delete_an_unused_customer_type(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customerType = CustomerType::create(['name' => 'Temporary']);

        $this->delete(route('billing-setup.customer-types.destroy', $customerType))
            ->assertRedirect(route('billing-setup.index'));

        $this->assertDatabaseMissing('customer_types', ['id' => $customerType->id]);
    }

    public function test_cleanup_migration_removes_only_unused_admin_customer_types(): void
    {
        $unusedType = CustomerType::create(['name' => 'admin']);
        $usedType = CustomerType::create(['name' => 'ADMIN']);
        $scheduledType = CustomerType::create(['name' => 'Admin']);
        Customer::create([
            'account_number' => 'ACC-000001',
            'full_name' => 'Test Customer',
            'customer_type_id' => $usedType->id,
        ]);
        RateSchedule::create([
            'customer_type' => $scheduledType->name,
            'effective_from' => '2026-01-01',
        ]);

        $migration = require database_path('migrations/2026_11_30_190000_remove_unused_admin_customer_type.php');
        $migration->up();

        $this->assertDatabaseMissing('customer_types', ['id' => $unusedType->id]);
        $this->assertDatabaseHas('customer_types', ['id' => $usedType->id]);
        $this->assertDatabaseHas('customer_types', ['id' => $scheduledType->id]);
    }

    public function test_customer_type_used_by_a_schedule_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customerType = CustomerType::create(['name' => 'Residential']);
        RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => '2026-01-01',
        ]);

        $this->from(route('billing-setup.index'))
            ->delete(route('billing-setup.customer-types.destroy', $customerType))
            ->assertRedirect(route('billing-setup.index'))
            ->assertSessionHasErrors('customer_type_action');

        $this->assertDatabaseHas('customer_types', ['id' => $customerType->id]);
    }

    public function test_billing_setup_page_loads_existing_rate_tiers(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customerType = CustomerType::create(['name' => 'Residential']);
        RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => today()->subDay()->toDateString(),
        ])->rateTiers()->create([
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => 14,
        ]);

        $this->get(route('billing-setup.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('customerTypes.0.id', $customerType->id)
                ->where('customerTypes.0.rate_schedules_count', 1)
                ->where('customerTypes.0.current_rate_label', '₱14.00/kWh')
                ->where('rateSchedules.0.customer_type', 'Residential')
                ->where('rateSchedules.0.rateTiers.0.rate_per_kwh', '14.0000')
            );
    }

    public function test_admin_can_add_an_effective_dated_flat_rate_schedule(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        CustomerType::create(['name' => 'Residential']);
        $effectiveFrom = now()->toDateString();
        $existingSchedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => '2026-01-01',
        ]);

        $this->post(route('billing-setup.rates.store'), [
            'customer_type' => 'Residential',
            'effective_from' => $effectiveFrom,
            'rate' => '18',
        ])->assertRedirect(route('billing-setup.index'));

        $newSchedule = RateSchedule::query()
            ->where('customer_type', 'Residential')
            ->whereDate('effective_from', $effectiveFrom)
            ->firstOrFail();
        $this->assertSame($effectiveFrom, $newSchedule->effective_from->toDateString());
        $this->assertNull($newSchedule->effective_to);
        $this->assertSame(now()->subDay()->toDateString(), $existingSchedule->fresh()->effective_to->toDateString());
        $this->assertDatabaseCount('rate_tiers', 1);
        $this->assertDatabaseHas('rate_tiers', [
            'rate_schedule_id' => $newSchedule->id,
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => 18,
        ]);
    }

    public function test_admin_can_edit_an_unused_rate_schedule(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        CustomerType::create(['name' => 'Residential']);
        CustomerType::create(['name' => 'Commercial']);
        $effectiveFrom = now()->toDateString();
        $previousSchedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => '2026-01-01',
        ]);
        $schedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => '2026-06-01',
        ]);
        $schedule->rateTiers()->create([
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => 14,
        ]);

        $this->put(route('billing-setup.rates.update', $schedule), [
            'customer_type' => 'Commercial',
            'effective_from' => $effectiveFrom,
            'rate' => '17',
        ])->assertRedirect(route('billing-setup.index'));

        $schedule->refresh();
        $this->assertSame('Commercial', $schedule->customer_type);
        $this->assertSame($effectiveFrom, $schedule->effective_from->toDateString());
        $this->assertNull($schedule->effective_to);
        $this->assertNull($previousSchedule->fresh()->effective_to);
        $this->assertDatabaseCount('rate_tiers', 1);
        $this->assertDatabaseHas('rate_tiers', [
            'rate_schedule_id' => $schedule->id,
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => 17,
        ]);
    }

    public function test_admin_can_delete_an_unused_rate_schedule_and_its_tiers(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $schedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => '2026-01-01',
        ]);
        $schedule->rateTiers()->create([
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => 14,
        ]);

        $this->delete(route('billing-setup.rates.destroy', $schedule))
            ->assertRedirect(route('billing-setup.index'));

        $this->assertDatabaseMissing('rate_schedules', ['id' => $schedule->id]);
        $this->assertDatabaseMissing('rate_tiers', ['rate_schedule_id' => $schedule->id]);
    }

    public function test_editing_a_used_rate_schedule_creates_a_version_and_keeps_old_bill_rate(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        CustomerType::create(['name' => 'Residential']);
        $effectiveFrom = now()->addMonthNoOverflow()->startOfMonth()->toDateString();
        $schedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => now()->subMonth()->toDateString(),
        ]);
        $schedule->rateTiers()->create([
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => 18,
        ]);
        $bill = $this->createBillForSchedule($schedule);
        $bill->billItems()->create([
            'description' => 'Tier 1: 0.00+ kWh',
            'quantity' => 100,
            'unit_price' => 18,
            'amount' => 1800,
        ]);

        $this->from(route('billing-setup.index'))
            ->put(route('billing-setup.rates.update', $schedule), [
                'customer_type' => 'Residential',
                'effective_from' => $effectiveFrom,
                'rate' => '20',
            ])
            ->assertRedirect(route('billing-setup.index'))
            ->assertSessionHasNoErrors();

        $newSchedule = RateSchedule::query()
            ->where('customer_type', 'Residential')
            ->whereDate('effective_from', $effectiveFrom)
            ->firstOrFail();
        $this->assertSame(now()->endOfMonth()->toDateString(), $schedule->fresh()->effective_to->toDateString());
        $this->assertDatabaseHas('rate_tiers', [
            'rate_schedule_id' => $schedule->id,
            'rate_per_kwh' => 18,
        ]);
        $this->assertDatabaseHas('bills', [
            'id' => $bill->id,
            'rate_schedule_id' => $schedule->id,
        ]);

        app(BillingService::class)->recalculateForReading($bill->currentReading);
        $this->assertDatabaseHas('bill_items', [
            'bill_id' => $bill->id,
            'unit_price' => 18,
            'amount' => 1800,
        ]);

        $nextReading = MeterReading::create([
            'meter_id' => $bill->currentReading->meter_id,
            'previous_reading' => 100,
            'current_reading' => 200,
            'consumption_kwh' => 100,
            'reading_date' => $effectiveFrom,
        ]);
        $nextPeriod = BillingPeriod::create([
            'period_start' => $effectiveFrom,
            'period_end' => $effectiveFrom,
            'due_date' => $effectiveFrom,
        ]);
        $nextBill = app(BillingService::class)->generate($nextReading, $nextPeriod);
        $this->assertSame($newSchedule->id, $nextBill->rate_schedule_id);
        $this->assertDatabaseHas('bill_items', [
            'bill_id' => $nextBill->id,
            'unit_price' => 20,
            'amount' => 2000,
        ]);

        $this->from(route('billing-setup.index'))
            ->delete(route('billing-setup.rates.destroy', $schedule))
            ->assertRedirect(route('billing-setup.index'))
            ->assertSessionHasErrors('rate_schedule');

        $this->assertDatabaseHas('rate_schedules', ['id' => $schedule->id]);
    }

    public function test_rate_schedule_dates_are_limited_to_today_through_the_end_of_next_month(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        CustomerType::create(['name' => 'Residential']);

        foreach ([now()->subDay(), now()->addMonthNoOverflow()->endOfMonth()->addDay()] as $date) {
            $this->from(route('billing-setup.index'))
                ->post(route('billing-setup.rates.store'), [
                    'customer_type' => 'Residential',
                    'effective_from' => $date->toDateString(),
                    'rate' => '18',
                ])
                ->assertRedirect(route('billing-setup.index'))
                ->assertSessionHasErrors('effective_from');
        }

        $this->assertSame(0, RateSchedule::query()->count());
    }

    public function test_staff_cannot_manage_customer_types(): void
    {
        $customerType = CustomerType::create(['name' => 'Residential']);
        $schedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => '2026-01-01',
        ]);
        $this->actingAs(User::factory()->create());

        $this->get(route('billing-setup.index'))->assertForbidden();
        $this->post(route('billing-setup.store'), ['name' => 'Custom'])->assertForbidden();
        $this->post(route('billing-setup.rates.store'), [])->assertForbidden();
        $this->put(route('billing-setup.rates.update', $schedule), [])->assertForbidden();
        $this->delete(route('billing-setup.rates.destroy', $schedule))->assertForbidden();
        $this->put(route('billing-setup.customer-types.update', $customerType), [])->assertForbidden();
        $this->delete(route('billing-setup.customer-types.destroy', $customerType))->assertForbidden();
    }

    private function createBillForSchedule(RateSchedule $schedule): Bill
    {
        $customer = Customer::create([
            'account_number' => 'ACC-000001',
            'full_name' => 'Test Customer',
            'customer_type_id' => CustomerType::query()->where('name', 'Residential')->value('id'),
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
            'meter_number' => 'MTR-0000001',
            'installed_at' => '2026-11-01',
            'is_active' => true,
        ]);
        $reading = MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 0,
            'current_reading' => 100,
            'consumption_kwh' => 100,
            'reading_date' => '2026-11-15',
        ]);
        $period = BillingPeriod::create([
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'due_date' => '2026-12-15',
        ]);
        $status = BillingStatus::create(['name' => 'Unpaid']);

        return $schedule->bills()->create([
            'customer_id' => $customer->id,
            'meter_reading_id' => $reading->id,
            'premise_id' => $premise->id,
            'billing_period_id' => $period->id,
            'previous_reading_id' => $reading->id,
            'current_reading_id' => $reading->id,
            'billing_status_id' => $status->id,
        ]);
    }
}
