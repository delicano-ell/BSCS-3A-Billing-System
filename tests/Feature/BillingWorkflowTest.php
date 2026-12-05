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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_reading_can_be_billed_using_the_selected_period_and_rate_tiers(): void
    {
        $this->actingAs(User::factory()->create());
        [$reading, $period] = $this->createBillingData();

        $this->get(route('billing-periods.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('billing-periods/index')
                ->has('periods.data', 1)
                ->where('periods.data.0.id', $period->id)
                ->where('periods.data.0.period_start', $period->period_start->toDateString())
                ->where('periods.data.0.period_end', $period->period_end->toDateString())
                ->where('periods.data.0.due_date', $period->due_date->toDateString())
                ->where('periods.data.0.bills_count', 0));

        $this->get(route('bills.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bills/index')
                ->where('showCreateDialog', true)
                ->has('createForm.periods', 1)
                ->has('createForm.readings', 1));

        $response = $this->post(route('bills.store'), [
            'billing_period_id' => $period->id,
            'meter_reading_id' => $reading->id,
        ]);
        $bill = Bill::query()->firstOrFail();
        $response->assertRedirect(route('bills.show', $bill));

        $this->get(route('billing-periods.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('billing-periods/index')
                ->where('periods.data.0.bills_count', 1));

        $this->assertDatabaseHas('bills', [
            'id' => $bill->id,
            'meter_reading_id' => $reading->id,
            'billing_period_id' => $period->id,
        ]);
        $this->assertDatabaseHas('bill_items', [
            'bill_id' => $bill->id,
            'quantity' => 100,
            'unit_price' => 8,
            'amount' => 800,
        ]);
        $this->assertDatabaseHas('bill_items', [
            'bill_id' => $bill->id,
            'quantity' => 50,
            'unit_price' => 10,
            'amount' => 500,
        ]);
        $this->assertSame('Unpaid', $bill->billingStatus->name);

        $this->get(route('bills.show', $bill))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bills/show')
                ->where('bill.total', '1300.00')
                ->where('bill.balance', '1300.00')
                ->where('bill.previous_reading', '100.00'));

        $this->get(route('bills.index', ['search' => 'Test Customer']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bills/index')
                ->where('search', 'Test Customer')
                ->has('bills.data', 1)
                ->where('bills.data.0.id', $bill->id));

        $this->get(route('bills.index', ['search' => 'Test_']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('bills/index')
                ->has('bills.data', 0));

        $this->from(route('bills.create'))
            ->post(route('bills.store'), [
                'billing_period_id' => $period->id,
                'meter_reading_id' => $reading->id,
            ])
            ->assertRedirect(route('bills.create'))
            ->assertSessionHasErrors('meter_reading_id');

        $this->assertSame(1, Bill::query()->count());
    }

    public function test_reading_must_fall_within_the_selected_billing_period(): void
    {
        $this->actingAs(User::factory()->create());
        [$reading, $period] = $this->createBillingData();
        $period->update([
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
        ]);

        $this->from(route('bills.create'))
            ->post(route('bills.store'), [
                'billing_period_id' => $period->id,
                'meter_reading_id' => $reading->id,
            ])
            ->assertRedirect(route('bills.create'))
            ->assertSessionHasErrors('meter_reading_id');

        $this->assertSame(0, Bill::query()->count());
    }

    public function test_billing_period_requires_valid_start_end_and_due_dates(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01'));
        $this->actingAs(User::factory()->admin()->create());

        $this->from(route('billing-periods.create'))
            ->post(route('billing-periods.store'), [
                'period_start' => '2026-11-30',
                'period_end' => '2026-11-01',
                'due_date' => '2026-10-15',
            ])
            ->assertRedirect(route('billing-periods.create'))
            ->assertSessionHasErrors(['period_end', 'due_date']);

        $this->assertSame(0, BillingPeriod::query()->count());

        $this->post(route('billing-periods.store'), [
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'due_date' => '2026-12-15',
        ])->assertRedirect(route('billing-periods.index'));

        $period = BillingPeriod::query()->firstOrFail();
        $this->assertSame('2026-11-01', $period->period_start->toDateString());
        $this->assertSame('2026-11-30', $period->period_end->toDateString());
        $this->assertSame('2026-12-15', $period->due_date->toDateString());
    }

    public function test_html_in_billing_period_dates_and_bill_ids_is_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [$reading, $period] = $this->createBillingData();

        $this->from(route('billing-periods.create'))
            ->post(route('billing-periods.store'), [
                'period_start' => '<b>2026-11-01</b>',
                'period_end' => '2026-11-30',
                'due_date' => '2026-12-15',
            ])
            ->assertRedirect(route('billing-periods.create'))
            ->assertSessionHasErrors('period_start');

        $this->assertSame(1, BillingPeriod::query()->count());

        $this->from(route('bills.create'))
            ->post(route('bills.store'), [
                'billing_period_id' => $period->id,
                'meter_reading_id' => '<b>'.$reading->id.'</b>',
            ])
            ->assertRedirect(route('bills.create'))
            ->assertSessionHasErrors('meter_reading_id');

        $this->assertSame(0, Bill::query()->count());
    }

    public function test_billing_period_dates_cannot_be_outside_ten_years_from_today(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->from(route('billing-periods.create'))
            ->post(route('billing-periods.store'), [
                'period_start' => '3300-02-01',
                'period_end' => '3300-02-28',
                'due_date' => '3300-03-15',
            ])
            ->assertRedirect(route('billing-periods.create'))
            ->assertSessionHasErrors(['period_start', 'period_end', 'due_date']);

        $this->assertSame(0, BillingPeriod::query()->count());
    }

    public function test_billing_period_cannot_be_longer_than_31_days(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $periodStart = now()->subDays(10)->toDateString();
        $periodEnd = now()->subDays(10)->addDays(32)->toDateString();
        $dueDate = now()->subDays(10)->addDays(40)->toDateString();

        $this->from(route('billing-periods.create'))
            ->post(route('billing-periods.store'), [
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'due_date' => $dueDate,
            ])
            ->assertRedirect(route('billing-periods.create'))
            ->assertSessionHasErrors('period_end');

        $this->assertSame(0, BillingPeriod::query()->count());
    }

    private function createBillingData(): array
    {
        $customerType = CustomerType::create(['name' => 'Residential']);
        $customer = Customer::create([
            'account_number' => 'ACC-000001',
            'full_name' => 'Test Customer',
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
            'meter_number' => 'MTR-0000001',
            'installed_at' => '2026-11-01',
            'is_active' => true,
        ]);
        $reading = MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 100,
            'current_reading' => 250,
            'consumption_kwh' => 150,
            'reading_date' => '2026-11-15',
        ]);
        $period = BillingPeriod::create([
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'due_date' => '2026-12-15',
        ]);
        $schedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => '2026-01-01',
        ]);
        $schedule->rateTiers()->createMany([
            ['min_kwh' => 0, 'max_kwh' => 100, 'rate_per_kwh' => 8],
            ['min_kwh' => 101, 'max_kwh' => 200, 'rate_per_kwh' => 10],
            ['min_kwh' => 201, 'max_kwh' => null, 'rate_per_kwh' => 12],
        ]);
        BillingStatus::create(['name' => 'Unpaid']);

        return [$reading, $period];
    }
}
