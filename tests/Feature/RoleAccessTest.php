<?php

namespace Tests\Feature;

use App\Models\Bill;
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
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_users_are_forbidden_from_all_admin_only_routes(): void
    {
        $staff = User::factory()->create();
        $records = $this->createRouteRecords();
        $this->actingAs($staff);

        $dates = $this->periodDates();

        $this->get(route('billing-periods.create'))->assertForbidden();
        $this->post(route('billing-periods.store'), $dates)->assertForbidden();
        $this->get(route('meter-readings.edit', $records['reading']))->assertForbidden();
        $this->put(route('meter-readings.update', $records['reading']), [
            'meter_id' => $records['reading']->meter_id,
            'previous_reading' => 5,
            'current_reading' => 30,
            'reading_date' => now()->toDateString(),
        ])->assertForbidden();
        $this->delete(route('meter-readings.destroy', $records['reading']))->assertForbidden();
        $this->delete(route('meters.destroy', $records['empty_meter']))->assertForbidden();
        $this->delete(route('payments.destroy', $records['payment']))->assertForbidden();
    }

    public function test_admin_users_can_use_all_admin_only_routes(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01'));
        $this->actingAs(User::factory()->admin()->create());
        $records = $this->createRouteRecords();

        $this->get(route('billing-periods.create'))->assertOk();
        $this->post(route('billing-periods.store'), $this->periodDates())
            ->assertRedirect(route('billing-periods.index'));

        $this->get(route('meter-readings.edit', $records['reading']))->assertOk();
        $this->put(route('meter-readings.update', $records['reading']), [
            'meter_id' => $records['reading']->meter_id,
            'current_reading' => 25,
            'reading_date' => now()->toDateString(),
        ])->assertRedirect(route('meter-readings.index'));
        $this->delete(route('meter-readings.destroy', $records['reading']))
            ->assertRedirect(route('meter-readings.index'));
        $this->delete(route('meters.destroy', $records['empty_meter']))
            ->assertRedirect(route('meter-readings.create'));
        $this->delete(route('payments.destroy', $records['payment']))
            ->assertRedirect(route('payments.index'));
    }

    public function test_opening_bills_and_meter_readings_keeps_the_signed_in_role(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->get(route('bills.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.id', $admin->id)
                ->where('auth.user.role', User::ROLE_ADMIN));

        $this->get(route('meter-readings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.id', $admin->id)
                ->where('auth.user.role', User::ROLE_ADMIN));
    }

    public function test_staff_users_can_still_record_readings_generate_bills_and_record_payments(): void
    {
        $staff = User::factory()->create();
        $this->assertTrue($staff->isStaff());
        $this->actingAs($staff);
        $records = $this->createRouteRecords();

        $this->post(route('meter-readings.store'), [
            'meter_id' => $records['reading']->meter_id,
            'current_reading' => 50,
            'reading_date' => now()->toDateString(),
        ])->assertRedirect(route('meter-readings.index'));
        $this->assertDatabaseHas('meter_readings', [
            'meter_id' => $records['reading']->meter_id,
            'current_reading' => 50,
        ]);

        $this->post(route('bills.store'), [
            'billing_period_id' => $records['period']->id,
            'meter_reading_id' => $records['reading']->id,
        ])->assertRedirect(route('bills.show', Bill::query()->where('meter_reading_id', $records['reading']->id)->firstOrFail()));

        $bill = Bill::query()->where('meter_reading_id', $records['reading']->id)->firstOrFail();
        $this->post(route('payments.store'), [
            'bill_id' => $bill->id,
            'payment_method_id' => $records['payment_method']->id,
            'amount_tendered' => '200.00',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ])->assertRedirect(route('payments.receipt', Payment::query()->latest('id')->firstOrFail()));

        $this->assertDatabaseHas('payments', [
            'bill_id' => $bill->id,
            'received_by' => $staff->id,
            'amount' => 200,
        ]);
    }

    public function test_guests_are_redirected_to_login_from_admin_only_routes(): void
    {
        $this->get(route('billing-periods.create'))->assertRedirect(route('login'));
    }

    private function createRouteRecords(): array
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
            'installed_at' => now()->toDateString(),
            'is_active' => true,
        ]);
        $reading = MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 5,
            'current_reading' => 25,
            'consumption_kwh' => 20,
            'reading_date' => now()->toDateString(),
        ]);
        $billingReading = MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 25,
            'current_reading' => 45,
            'consumption_kwh' => 20,
            'reading_date' => now()->toDateString(),
        ]);
        $period = BillingPeriod::create([
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(),
        ]);
        $rateSchedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => now()->startOfYear()->toDateString(),
        ]);
        $rateSchedule->rateTiers()->create([
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => 10,
        ]);
        $status = BillingStatus::firstOrCreate(['name' => 'Unpaid']);
        $bill = Bill::create([
            'customer_id' => $customer->id,
            'meter_reading_id' => $billingReading->id,
            'premise_id' => $premise->id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => $rateSchedule->id,
            'previous_reading_id' => $billingReading->id,
            'current_reading_id' => $billingReading->id,
            'billing_status_id' => $status->id,
            'issued_at' => now(),
        ]);
        $bill->billItems()->create([
            'description' => 'Electricity usage',
            'quantity' => 20,
            'unit_price' => 10,
            'amount' => 200,
        ]);
        $paymentMethod = PaymentMethod::create(['name' => 'Cash']);
        $payment = new Payment([
            'bill_id' => $bill->id,
            'payment_method_id' => $paymentMethod->id,
            'amount' => 50,
            'amount_tendered' => 50,
            'change_amount' => 0,
            'reference_no' => 'PAY-20261111-ROLE01',
            'paid_at' => now(),
        ]);
        $payment->received_by = User::query()->firstOrFail()->id;
        $payment->save();
        $emptyMeter = Meter::create([
            'premise_id' => $premise->id,
            'meter_number' => 'MTR-0000002',
            'installed_at' => now()->toDateString(),
            'is_active' => true,
        ]);

        return [
            'reading' => $reading,
            'period' => $period,
            'payment_method' => $paymentMethod,
            'payment' => $payment,
            'empty_meter' => $emptyMeter,
        ];
    }

    private function periodDates(): array
    {
        $start = now()->startOfMonth();

        return [
            'period_start' => $start->toDateString(),
            'period_end' => $start->copy()->addDays(30)->toDateString(),
            'due_date' => $start->copy()->addDays(40)->toDateString(),
        ];
    }
}
