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
use App\Services\AdminDashboardService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminDashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $customerCount = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-18 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_returns_exactly_the_admin_dashboard_keys(): void
    {
        $data = $this->dashboard(User::factory()->admin()->create());

        $this->assertSame([
            'periods',
            'selected_period_id',
            'summary',
            'overdue',
            'top_overdue_customers',
            'collections_by_user',
            'payment_methods',
            'needs_attention',
            'charts',
        ], array_keys($data));
    }

    public function test_staff_users_cannot_build_the_admin_dashboard(): void
    {
        $this->expectException(AuthorizationException::class);

        $this->dashboard(User::factory()->create());
    }

    public function test_it_returns_zero_values_when_there_is_no_billing_period(): void
    {
        $data = $this->dashboard(User::factory()->admin()->create());

        $this->assertSame([], $data['periods']);
        $this->assertNull($data['selected_period_id']);
        $this->assertSame([
            'billed' => '0.00',
            'collected' => '0.00',
            'outstanding' => '0.00',
            'collection_rate' => '0.0',
        ], $data['summary']);
        $this->assertSame([], $data['payment_methods']);
        $this->assertSame(['meters_without_reading' => 0, 'unbilled_readings' => 0], $data['needs_attention']);
        $this->assertSame([], $data['charts']['billed_vs_collected']);
        $this->assertSame([], $data['charts']['consumption_by_type']);
    }

    public function test_the_latest_period_is_the_default_and_another_period_changes_the_numbers(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $oldPeriod = $this->createPeriod('2026-09-01', '2026-09-30', '2026-10-05');
        $latestPeriod = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');

        $oldBill = $this->createBill('100.00', $oldPeriod, '2026-09-15');
        $this->createPayment($oldBill, $cashier, '100.00', '2026-10-01 09:00:00');

        $paidPartly = $this->createBill('100.00', $latestPeriod, '2026-11-10');
        $this->createBill('50.50', $latestPeriod, '2026-11-11');
        // Payments are normally the full balance; a smaller one is created directly to test the cents maths.
        $this->createPayment($paidPartly, $cashier, '40.00', '2026-11-12 09:00:00');

        $default = $this->dashboard($admin);
        $this->assertSame($latestPeriod->id, $default['selected_period_id']);
        $this->assertSame([$latestPeriod->id, $oldPeriod->id], array_column($default['periods'], 'id'));
        $this->assertSame([
            'billed' => '150.50',
            'collected' => '40.00',
            'outstanding' => '110.50',
            'collection_rate' => '26.6',
        ], $default['summary']);

        $old = $this->dashboard($admin, (string) $oldPeriod->id);
        $this->assertSame($oldPeriod->id, $old['selected_period_id']);
        $this->assertSame([
            'billed' => '100.00',
            'collected' => '100.00',
            'outstanding' => '0.00',
            'collection_rate' => '100.0',
        ], $old['summary']);

    }

    public function test_bad_period_values_fall_back_to_the_latest_period_without_leaking_or_crashing(): void
    {
        $admin = User::factory()->admin()->create();
        $this->createPeriod('2026-09-01', '2026-09-30', '2026-10-05');
        $latestPeriod = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');

        foreach (['<b>1</b>', '999999', 'abc', '1 OR 1=1', "1'; DROP TABLE bills;--", '-5', '0', '', '   ', ['1'], 1.5, null, 99999999999999999999] as $bad) {
            $data = $this->dashboard($admin, $bad);

            $this->assertSame($latestPeriod->id, $data['selected_period_id'], 'Failed for: '.json_encode($bad));
        }

        $this->assertTrue(DB::getSchemaBuilder()->hasTable('bills'));
    }

    public function test_spaces_around_the_period_are_cleaned_but_html_inside_it_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $oldPeriod = $this->createPeriod('2026-09-01', '2026-09-30', '2026-10-05');
        $latestPeriod = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');

        $this->assertSame($oldPeriod->id, $this->dashboard($admin, "  {$oldPeriod->id}  ")['selected_period_id']);
        $this->assertSame($oldPeriod->id, $this->dashboard($admin, $oldPeriod->id)['selected_period_id']);
        $this->assertSame($latestPeriod->id, $this->dashboard($admin, "<b>{$oldPeriod->id}</b>")['selected_period_id']);
        $this->assertSame($latestPeriod->id, $this->dashboard($admin, "{$oldPeriod->id}<script>alert(1)</script>")['selected_period_id']);
    }

    public function test_overdue_amount_top_customers_and_disconnected_meters_use_the_billing_rules(): void
    {
        config(['billing.disconnection_grace_days' => 2]);
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $oldPeriod = $this->createPeriod('2026-09-01', '2026-09-30', '2026-11-10'); // 8 days overdue
        $recentPeriod = $this->createPeriod('2026-10-01', '2026-10-31', '2026-11-17'); // 1 day overdue
        $futurePeriod = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05'); // not due yet

        $big = $this->createBill('300.00', $oldPeriod, '2026-09-10');
        $small = $this->createBill('40.25', $recentPeriod, '2026-10-10');
        $paid = $this->createBill('999.00', $oldPeriod, '2026-09-11');
        $this->createPayment($paid, $cashier, '999.00', '2026-11-01 09:00:00');
        $this->createBill('500.00', $futurePeriod, '2026-11-10');

        $data = $this->dashboard($admin);

        $this->assertSame('340.25', $data['overdue']['amount']);
        $this->assertSame(2, $data['overdue']['bills_count']);
        // Only the 8-day-overdue meter is past the 2-day grace period.
        $this->assertSame(1, $data['overdue']['disconnected_meter_count']);

        $this->assertCount(2, $data['top_overdue_customers']);
        $this->assertSame($big['customer']->id, $data['top_overdue_customers'][0]['customer_id']);
        $this->assertSame('300.00', $data['top_overdue_customers'][0]['balance']);
        $this->assertSame($small['customer']->id, $data['top_overdue_customers'][1]['customer_id']);
        $this->assertSame('40.25', $data['top_overdue_customers'][1]['balance']);
        $this->assertSame(1, $data['top_overdue_customers'][0]['bills_count']);
    }

    public function test_top_overdue_customers_is_limited_to_five(): void
    {
        $admin = User::factory()->admin()->create();
        $period = $this->createPeriod('2026-09-01', '2026-09-30', '2026-11-10');

        foreach (['10.00', '20.00', '30.00', '40.00', '50.00', '60.00', '70.00'] as $amount) {
            $this->createBill($amount, $period, '2026-09-10');
        }

        $balances = array_column($this->dashboard($admin)['top_overdue_customers'], 'balance');

        $this->assertSame(['70.00', '60.00', '50.00', '40.00', '30.00'], $balances);
    }

    public function test_collections_by_user_split_today_and_this_month_per_user(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Aaron']);
        $staffA = User::factory()->create(['name' => 'Staff Ana']);
        $staffB = User::factory()->create(['name' => 'Staff Ben']);
        $period = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $bill = $this->createBill('1000.00', $period, '2026-11-02');

        $this->createPayment($bill, $staffA, '12.34', '2026-11-18 08:00:00');
        $this->createPayment($bill, $staffA, '1.00', '2026-11-18 10:30:00');
        $this->createPayment($bill, $staffA, '2.00', '2026-11-10 09:00:00');
        $this->createPayment($bill, $staffA, '500.00', '2026-10-30 09:00:00'); // previous month: excluded
        $this->createPayment($bill, $staffB, '9.99', '2026-11-05 09:00:00');
        $this->createPayment($bill, $admin, '0.50', '2026-11-18 11:00:00');

        $rows = [];
        foreach ($this->dashboard($admin)['collections_by_user'] as $row) {
            $rows[$row['name']] = $row;
        }

        $this->assertSame(['Admin Aaron', 'Staff Ana', 'Staff Ben'], array_keys($rows));

        $this->assertSame(2, $rows['Staff Ana']['today_count']);
        $this->assertSame('13.34', $rows['Staff Ana']['today_total']);
        $this->assertSame(3, $rows['Staff Ana']['month_count']);
        $this->assertSame('15.34', $rows['Staff Ana']['month_total']);

        $this->assertSame(0, $rows['Staff Ben']['today_count']);
        $this->assertSame('0.00', $rows['Staff Ben']['today_total']);
        $this->assertSame(1, $rows['Staff Ben']['month_count']);
        $this->assertSame('9.99', $rows['Staff Ben']['month_total']);

        $this->assertSame(1, $rows['Admin Aaron']['today_count']);
        $this->assertSame('0.50', $rows['Admin Aaron']['today_total']);
        $this->assertSame('admin', $rows['Admin Aaron']['role']);
    }

    public function test_payment_methods_are_grouped_for_the_selected_period_and_add_up_to_collected(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $otherPeriod = $this->createPeriod('2026-09-01', '2026-09-30', '2026-10-05');
        $period = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $bill = $this->createBill('500.00', $period, '2026-11-02');
        $otherBill = $this->createBill('80.00', $otherPeriod, '2026-09-02');

        $this->createPayment($bill, $cashier, '100.00', '2026-11-03 09:00:00', 'Cash');
        $this->createPayment($bill, $cashier, '50.25', '2026-11-04 09:00:00', 'Cash');
        $this->createPayment($bill, $cashier, '200.00', '2026-11-05 09:00:00', 'GCash');
        $this->createPayment($otherBill, $cashier, '80.00', '2026-10-01 09:00:00', 'Bank Transfer');

        $data = $this->dashboard($admin);

        $this->assertSame([
            ['method' => 'GCash', 'payments_count' => 1, 'total' => '200.00'],
            ['method' => 'Cash', 'payments_count' => 2, 'total' => '150.25'],
        ], $data['payment_methods']);
        $this->assertSame('350.25', $data['summary']['collected']);
    }

    public function test_needs_attention_counts_meters_without_a_reading_and_unbilled_readings(): void
    {
        $admin = User::factory()->admin()->create();
        $period = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');

        $this->createBill('10.00', $period, '2026-11-05');
        $this->createBill('10.00', $period, '2026-10-05'); // reading outside the period -> meter has no reading in it
        $this->createBill('10.00', $period, '2026-11-06', false); // inactive meter -> not counted
        $unbilledMeter = $this->createMeter('2026-11-07');
        MeterReading::create([
            'meter_id' => $unbilledMeter->id,
            'previous_reading' => 0,
            'current_reading' => 5,
            'consumption_kwh' => 5,
            'reading_date' => '2026-11-07',
        ]);
        $this->createMeter('2026-11-08'); // active, never read

        $data = $this->dashboard($admin);

        $this->assertSame(2, $data['needs_attention']['meters_without_reading']);
        $this->assertSame(1, $data['needs_attention']['unbilled_readings']);
    }

    public function test_billed_vs_collected_has_at_most_six_periods_oldest_to_newest_with_whole_cent_totals(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $periods = [];

        for ($month = 1; $month <= 7; $month++) {
            $periods[] = $this->createPeriod(
                sprintf('2026-%02d-01', $month),
                sprintf('2026-%02d-28', $month),
                sprintf('2026-%02d-30', $month),
            );
        }

        foreach ($periods as $period) {
            $bill = $this->createBill('10.01', $period, '2026-11-10')['bill'];
            $this->createPayment($bill, $cashier, '4.01', '2026-11-18 09:00:00');
        }

        $charts = $this->dashboard($admin)['charts']['billed_vs_collected'];

        $this->assertCount(6, $charts);
        $this->assertSame(array_slice(array_column($periods, 'id'), 1), array_column($charts, 'period_id'));
        $this->assertSame('10.01', $charts[0]['billed']);
        $this->assertSame('4.01', $charts[0]['collected']);
    }

    public function test_consumption_by_type_totals_only_the_selected_billing_period(): void
    {
        $admin = User::factory()->admin()->create();
        $oldPeriod = $this->createPeriod('2026-09-01', '2026-09-30', '2026-10-05');
        $selectedPeriod = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');

        $residential = $this->createBill('100.00', $selectedPeriod, '2026-11-10');
        $residential['reading']->update(['consumption_kwh' => 12.5]);

        $commercial = $this->createBill('100.00', $selectedPeriod, '2026-11-11');
        $commercial['reading']->update(['consumption_kwh' => 30]);
        $commercialType = CustomerType::create(['name' => 'Commercial']);
        $commercial['customer']->update(['customer_type_id' => $commercialType->id]);

        $old = $this->createBill('100.00', $oldPeriod, '2026-09-10');
        $old['reading']->update(['consumption_kwh' => 999]);

        $charts = $this->dashboard($admin, (string) $selectedPeriod->id)['charts']['consumption_by_type'];

        $this->assertSame([
            ['customer_type' => 'Commercial', 'kwh' => '30.00'],
            ['customer_type' => 'Residential', 'kwh' => '12.50'],
        ], $charts);
    }

    public function test_the_number_of_queries_does_not_grow_with_more_data(): void
    {
        $admin = User::factory()->admin()->create();
        $cashier = User::factory()->create();
        $period = $this->createPeriod('2026-09-01', '2026-09-30', '2026-11-10');
        $this->seedBillsAndPayments(3, $period, $cashier);

        $small = $this->countQueries($admin);

        $this->seedBillsAndPayments(12, $period, $cashier);

        $this->assertSame($small, $this->countQueries($admin));
    }

    private function dashboard(User $user, mixed $period = null): array
    {
        return app(AdminDashboardService::class)->forAdmin($user, $period);
    }

    private function countQueries(User $admin): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->dashboard($admin);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    private function seedBillsAndPayments(int $count, BillingPeriod $period, User $cashier): void
    {
        for ($i = 0; $i < $count; $i++) {
            $bill = $this->createBill('100.00', $period, '2026-09-10')['bill'];
            $this->createPayment($bill, $cashier, '25.00', '2026-11-18 09:00:00');
        }
    }

    private function createPeriod(string $start, string $end, string $due): BillingPeriod
    {
        return BillingPeriod::create([
            'period_start' => $start,
            'period_end' => $end,
            'due_date' => $due,
        ]);
    }

    private function createMeter(string $installedAt, bool $active = true, ?Customer $customer = null): Meter
    {
        $number = ++$this->customerCount;
        $customerType = CustomerType::firstOrCreate(['name' => 'Residential']);
        $customer ??= Customer::create([
            'account_number' => sprintf('ACC-%06d', $number),
            'full_name' => 'Admin Dashboard Customer '.$number,
            'customer_type_id' => $customerType->id,
        ]);
        $premise = Premise::create([
            'customer_id' => $customer->id,
            'street' => '1 Main Street',
            'barangay' => 'Central',
            'city' => 'Test City',
            'province' => 'Test Province',
        ]);

        return Meter::create([
            'premise_id' => $premise->id,
            'meter_number' => sprintf('MTR-%07d', $number),
            'installed_at' => $installedAt,
            'is_active' => $active,
        ]);
    }

    /**
     * @return array{bill: Bill, customer: Customer, meter: Meter, reading: MeterReading}
     */
    private function createBill(string $amount, BillingPeriod $period, string $readingDate, bool $active = true): array
    {
        $meter = $this->createMeter($readingDate, $active);
        $customer = $meter->premise->customer;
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
            'premise_id' => $meter->premise_id,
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

        return compact('bill', 'customer', 'meter', 'reading');
    }

    private function createPayment(Bill|array $bill, User $user, string $amount, string $paidAt, string $method = 'Cash'): Payment
    {
        $bill = is_array($bill) ? $bill['bill'] : $bill;
        $paymentMethod = PaymentMethod::firstOrCreate(['name' => $method]);
        $payment = new Payment([
            'bill_id' => $bill->id,
            'payment_method_id' => $paymentMethod->id,
            'amount' => $amount,
            'amount_tendered' => $amount,
            'change_amount' => '0.00',
            'reference_no' => 'ADM-'.str_pad((string) (Payment::query()->count() + 1), 8, '0', STR_PAD_LEFT),
            'paid_at' => $paidAt,
        ]);
        $payment->received_by = $user->id;
        $payment->save();

        return $payment;
    }
}