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
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_staff_dashboard_has_only_staff_dashboard_data(): void
    {
        $staff = User::factory()->create();
        $this->actingAs($staff);

        $response = $this->get(route('dashboard'))->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('dashboard/staff')
            ->has('my_collections_today')
            ->has('bills_to_collect')
            ->has('due_soon_count')
            ->has('disconnected_meters')
            ->has('readings_to_do')
            ->has('my_recent_payments')
            ->missing('admin_figures'));

        $data = app(DashboardService::class)->forStaff($staff);
        $this->assertSame([
            'my_collections_today',
            'bills_to_collect',
            'due_soon_count',
            'disconnected_meters',
            'readings_to_do',
            'my_recent_payments',
        ], array_keys($data));
    }

        public function test_admin_dashboard_shows_the_admin_page_and_no_staff_data(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('dashboard/admin')
                ->has('summary')
                ->missing('my_collections_today')
                ->missing('bills_to_collect'));
    }

    public function test_staff_collections_count_only_their_payments_from_today(): void
    {
        $staff = User::factory()->create();
        $otherStaff = User::factory()->create();
        $bill = $this->createBill(1)['bill'];
        $this->createPayment($bill, $staff, '12.34', now());
        $this->createPayment($bill, $otherStaff, '99.99', now());
        $this->createPayment($bill, $staff, '2.00', now()->subDay());
        $this->actingAs($staff);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('my_collections_today.count', 1)
                ->where('my_collections_today.total', '12.34')
                ->has('my_recent_payments', 2)
                ->where('my_recent_payments.0.amount', '12.34'));
    }

    public function test_bills_to_collect_excludes_paid_bills_orders_by_due_date_and_keeps_cents(): void
    {
        $staff = User::factory()->create();
        $lateDueBill = $this->createBill(1, '100.00', $this->createPeriod(now()->addDays(3)->toDateString()))['bill'];
        $earlyDueBill = $this->createBill(2, '20.00', $this->createPeriod(now()->subDay()->toDateString()))['bill'];
        $paidBill = $this->createBill(3, '25.00', $this->createPeriod(now()->addDay()->toDateString()))['bill'];
        $this->createPayment($lateDueBill, $staff, '39.99', now());
        $this->createPayment($earlyDueBill, $staff, '5.00', now());
        $this->createPayment($paidBill, $staff, '25.00', now());
        $this->actingAs($staff);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('bills_to_collect', 2)
                ->where('bills_to_collect.0.id', $earlyDueBill->id)
                ->where('bills_to_collect.0.balance', '15.00')
                ->where('bills_to_collect.1.id', $lateDueBill->id)
                ->where('bills_to_collect.1.balance', '60.01')
                ->where('due_soon_count', 1));
    }

    public function test_disconnected_meters_and_readings_to_do_use_the_period_and_billing_rules(): void
    {
        config([
            'billing.disconnection_grace_days' => 2,
            'billing.reconnection_fee' => 123.45,
        ]);
        $staff = User::factory()->create();
        $currentPeriod = $this->createPeriod(
            now()->addDays(2)->toDateString(),
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        );
        $oldPeriod = $this->createPeriod(
            now()->subDays(3)->toDateString(),
            now()->subMonths(2)->startOfMonth()->toDateString(),
            now()->subMonth()->endOfMonth()->toDateString(),
        );
        $disconnected = $this->createBill(1, '45.50', $oldPeriod, $oldPeriod->period_end->toDateString());
        $this->createBill(2, '10.00', $currentPeriod, now()->toDateString());
        $this->createBill(3, '5.00', $currentPeriod, $oldPeriod->period_end->toDateString(), false);
        $this->createBill(4, '7.00', $currentPeriod, $oldPeriod->period_end->toDateString());
        $this->actingAs($staff);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('disconnected_meters.count', 1)
                ->where('disconnected_meters.items.0.meter_number', $disconnected['meter']->meter_number)
                ->where('disconnected_meters.items.0.customer_name', $disconnected['customer']->full_name)
                ->where('disconnected_meters.items.0.balance', '45.50')
                ->where('disconnected_meters.items.0.reconnection_fee', '123.45')
                ->where('readings_to_do.count', 2)
                ->where('readings_to_do.items.0.id', $disconnected['meter']->id));
    }

    public function test_readings_to_do_is_empty_when_no_billing_period_exists(): void
    {
        $staff = User::factory()->create();
        $customerType = CustomerType::firstOrCreate(['name' => 'Residential']);
        $customer = Customer::create([
            'account_number' => 'ACC-000001',
            'full_name' => 'Unbilled Dashboard Customer',
            'customer_type_id' => $customerType->id,
        ]);
        $premise = Premise::create([
            'customer_id' => $customer->id,
            'street' => '1 Main Street',
            'barangay' => 'Central',
            'city' => 'Test City',
            'province' => 'Test Province',
        ]);
        Meter::create([
            'premise_id' => $premise->id,
            'meter_number' => 'MTR-0000001',
            'installed_at' => now()->toDateString(),
            'is_active' => true,
        ]);
        $this->actingAs($staff);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('readings_to_do.count', 0)
                ->has('readings_to_do.items', 0));
    }

    /**
     * @return array{bill: Bill, customer: Customer, meter: Meter, reading: MeterReading, period: BillingPeriod}
     */
    private function createBill(
        int $number,
        string $amount = '100.00',
        ?BillingPeriod $period = null,
        ?string $readingDate = null,
        bool $active = true,
    ): array {
        $period ??= $this->createPeriod(
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
            now()->addDays(5)->toDateString(),
        );
        $readingDate ??= now()->toDateString();
        $customerType = CustomerType::firstOrCreate(['name' => 'Residential']);
        $customer = Customer::create([
            'account_number' => sprintf('ACC-%06d', $number),
            'full_name' => 'Dashboard Customer '.$number,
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
            'meter_number' => sprintf('MTR-%07d', $number),
            'installed_at' => $readingDate,
            'is_active' => $active,
        ]);
        $reading = MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 0,
            'current_reading' => 10,
            'consumption_kwh' => 10,
            'reading_date' => $readingDate,
        ]);
        $status = BillingStatus::firstOrCreate(['name' => 'Unpaid']);
        $schedule = RateSchedule::firstOrCreate([
            'customer_type' => 'Residential',
            'effective_from' => '2020-01-01',
        ]);
        $bill = Bill::create([
            'customer_id' => $customer->id,
            'meter_reading_id' => $reading->id,
            'premise_id' => $premise->id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => $schedule->id,
            'previous_reading_id' => $reading->id,
            'current_reading_id' => $reading->id,
            'billing_status_id' => $status->id,
            'issued_at' => now(),
        ]);
        $bill->billItems()->create([
            'description' => 'Electricity usage',
            'quantity' => 1,
            'unit_price' => $amount,
            'amount' => $amount,
        ]);

        return compact('bill', 'customer', 'meter', 'reading', 'period');
    }

    private function createPeriod(
        string $dueDate,
        ?string $periodStart = null,
        ?string $periodEnd = null,
    ): BillingPeriod {
        if ($periodStart === null || $periodEnd === null) {
            $periodStart = now()->startOfMonth()->toDateString();
            $periodEnd = now()->endOfMonth()->toDateString();
        }

        return BillingPeriod::create([
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'due_date' => $dueDate,
        ]);
    }

    private function createPayment(Bill $bill, User $user, string $amount, $paidAt): Payment
    {
        $method = PaymentMethod::firstOrCreate(['name' => 'Cash']);
        $payment = new Payment([
            'bill_id' => $bill->id,
            'payment_method_id' => $method->id,
            'amount' => $amount,
            'amount_tendered' => $amount,
            'change_amount' => '0.00',
            'reference_no' => 'DASH-'.str_pad((string) (Payment::query()->count() + 1), 8, '0', STR_PAD_LEFT),
            'paid_at' => $paidAt,
        ]);
        $payment->received_by = $user->id;
        $payment->save();

        return $payment;
    }
}
