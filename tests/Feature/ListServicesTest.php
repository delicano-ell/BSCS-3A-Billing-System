<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\BillingStatus;
use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\PaymentMethod;
use App\Models\Premise;
use App\Models\RateSchedule;
use App\Models\User;
use App\Services\BillingPeriodService;
use App\Services\BillService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListServicesTest extends TestCase
{
    use RefreshDatabase;

    private int $counter = 0;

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

    public function test_bill_list_returns_the_rows_the_page_needs(): void
    {
        $period = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $this->createBill('Alpha Santos', '100.00', $period);

        $result = (new BillService())->list();

        $this->assertSame(['bills', 'search', 'status', 'stats'], array_keys($result));
        $this->assertSame('', $result['search']);
        $this->assertSame('all', $result['status']);
        $this->assertCount(1, $result['bills']->items());

        $row = $result['bills']->items()[0];
        $this->assertSame(
            [
                'id',
                'customer_name',
                'meter_number',
                'period',
                'due_date',
                'total',
                'paid',
                'balance',
                'status',
                'is_disconnected',
                'receipt_payment_id',
            ],
            array_keys($row),
        );
        $this->assertSame('Alpha Santos', $row['customer_name']);
        $this->assertSame('MTR-0000001', $row['meter_number']);
        $this->assertSame('2026-11-01 — 2026-11-30', $row['period']);
        $this->assertSame('2026-12-05', $row['due_date']);
        $this->assertSame('100.00', $row['total']);
        $this->assertSame('0.00', $row['paid']);
        $this->assertSame('100.00', $row['balance']);
        $this->assertFalse($row['is_disconnected']);
        $this->assertNull($row['receipt_payment_id']);
        $this->assertSame([
            'totalBilled' => '100.00',
            'totalCollected' => '0.00',
            'outstandingBalance' => '100.00',
            'collectionRate' => '0.0',
            'totalCount' => 1,
            'paidCount' => 0,
            'unpaidCount' => 1,
            'overdueCount' => 0,
        ], $result['stats']);
    }

    public function test_bill_summary_and_status_filters_use_full_balance_and_due_date(): void
    {
        $future = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $past = $this->createPeriod('2026-10-01', '2026-10-31', '2026-11-10');
        $paidBill = $this->createBill('Paid Customer', '100.00', $future);
        $this->createBill('Unpaid Customer', '50.00', $future);
        $this->createBill('Overdue Customer', '75.00', $past);
        $partiallyPaidBill = $this->createBill('Partial Customer', '100.00', $future);
        $paymentMethod = PaymentMethod::firstOrCreate(['name' => 'Cash']);
        $paidBill->payments()->create([
            'payment_method_id' => $paymentMethod->id,
            'amount' => '100.00',
            'amount_tendered' => '100.00',
            'change_amount' => '0.00',
            'reference_no' => 'PAY-PAID-001',
            'paid_at' => now(),
        ]);
        $partiallyPaidBill->payments()->create([
            'payment_method_id' => $paymentMethod->id,
            'amount' => '50.00',
            'amount_tendered' => '50.00',
            'change_amount' => '0.00',
            'reference_no' => 'PAY-PARTIAL-001',
            'paid_at' => now(),
        ]);

        $service = new BillService();
        $all = $service->list();

        $this->assertSame('325.00', $all['stats']['totalBilled']);
        $this->assertSame('150.00', $all['stats']['totalCollected']);
        $this->assertSame('175.00', $all['stats']['outstandingBalance']);
        $this->assertSame('46.2', $all['stats']['collectionRate']);
        $this->assertSame([4, 1, 2, 1], [
            $all['stats']['totalCount'],
            $all['stats']['paidCount'],
            $all['stats']['unpaidCount'],
            $all['stats']['overdueCount'],
        ]);
        $this->assertSame(['Paid Customer'], array_column($service->list(null, 'paid')['bills']->items(), 'customer_name'));
        $this->assertEqualsCanonicalizing(
            ['Unpaid Customer', 'Partial Customer'],
            array_column($service->list(null, 'unpaid')['bills']->items(), 'customer_name'),
        );
        $this->assertSame(['Overdue Customer'], array_column($service->list(null, 'overdue')['bills']->items(), 'customer_name'));
    }

    public function test_bill_export_returns_filtered_csv(): void
    {
        $this->actingAs(User::factory()->create());
        $future = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $past = $this->createPeriod('2026-10-01', '2026-10-31', '2026-11-10');
        $this->createBill('Unpaid Customer', '100.00', $future);
        $this->createBill('Overdue Customer', '75.00', $past);

        $response = $this->get(route('bills.export', ['status' => 'unpaid']));

        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Unpaid Customer', $response->streamedContent());
        $this->assertStringNotContainsString('Overdue Customer', $response->streamedContent());
    }

    public function test_bill_list_search_finds_by_customer_name_ignoring_case_and_spaces(): void
    {
        $period = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $this->createBill('Alpha Santos', '100.00', $period);
        $this->createBill('Bravo Reyes', '50.00', $period);

        $result = (new BillService())->list('  alpha  ');

        $this->assertSame('alpha', $result['search']);
        $this->assertSame(['Alpha Santos'], array_column($result['bills']->items(), 'customer_name'));
    }

    public function test_bill_list_search_removes_html_and_bad_values_without_crashing(): void
    {
        $period = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $this->createBill('Alpha Santos', '100.00', $period);

        foreach (['<script>alert(1)</script>', '<b>Alpha</b>', "Alpha\x00\x07", ['Alpha'], 12, null] as $dirty) {
            $result = (new BillService())->list($dirty);

            $this->assertStringNotContainsString('<', $result['search'], 'Failed for: '.json_encode($dirty));
            $this->assertStringNotContainsString('>', $result['search'], 'Failed for: '.json_encode($dirty));
            $this->assertStringNotContainsString("\x00", $result['search'], 'Failed for: '.json_encode($dirty));
        }
    }

    public function test_bill_list_search_wildcards_are_matched_literally(): void
    {
        $period = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $this->createBill('Alpha Santos', '100.00', $period);
        $this->createBill('Bravo Reyes', '50.00', $period);

        foreach (['%', '_', '!'] as $wildcard) {
            $this->assertSame(0, (new BillService())->list($wildcard)['bills']->total(), 'Failed for: '.$wildcard);
        }
    }

    public function test_bill_list_search_is_limited_to_one_hundred_characters(): void
    {
        $result = (new BillService())->list(str_repeat('a', 150));

        $this->assertSame(100, mb_strlen($result['search']));
    }

    public function test_billing_period_list_is_newest_first_with_bill_counts(): void
    {
        $old = $this->createPeriod('2026-09-01', '2026-09-30', '2026-10-05');
        $latest = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $this->createBill('Alpha Santos', '100.00', $latest);
        $this->createBill('Bravo Reyes', '50.00', $latest);

        $items = (new BillingPeriodService)->list()['periods']->items();

        $this->assertSame([$latest->id, $old->id], array_column($items, 'id'));
        $this->assertSame(
            ['id', 'period_start', 'period_end', 'due_date', 'cycle_duration_days', 'bills_count'],
            array_keys($items[0]),
        );
        $this->assertSame([30, 30], array_column($items, 'cycle_duration_days'));
        $this->assertSame([2, 0], array_column($items, 'bills_count'));
    }

    public function test_billing_period_list_filters_by_bill_presence_and_searches_dates(): void
    {
        $withBills = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $empty = $this->createPeriod('2026-10-01', '2026-10-31', '2026-11-05');
        $this->createBill('Alpha Santos', '100.00', $withBills);
        $this->createBill('Bravo Reyes', '50.00', $withBills);

        $service = new BillingPeriodService;
        $all = $service->list();

        $this->assertSame([
            'totalPeriods' => 2,
            'totalLinkedBills' => 2,
            'withBillsCount' => 1,
            'emptyCount' => 1,
            'latestDueDate' => '2026-12-05',
        ], $all['stats']);
        $this->assertSame([$withBills->id], array_column($service->list(null, 'with_bills')['periods']->items(), 'id'));
        $this->assertSame([$empty->id], array_column($service->list(null, 'empty')['periods']->items(), 'id'));
        $searchResult = $service->list('2026-11-05');
        $this->assertSame('2026-11-05', $searchResult['search']);
        $this->assertSame([$empty->id], array_column($searchResult['periods']->items(), 'id'));
    }

    public function test_the_bills_and_billing_periods_pages_still_load(): void
    {
        $period = $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $this->createBill('Alpha Santos', '100.00', $period);
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('bills.index', ['search' => 'alpha']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('bills/index')
                ->where('search', 'alpha')
                ->has('bills.data', 1));

        $this->get(route('billing-periods.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('billing-periods/index')
                ->has('periods.data', 1)
                ->where('stats.totalPeriods', 1)
                ->where('stats.totalLinkedBills', 1)
                ->where('status', 'all'));

        $this->get(route('billing-periods.create', ['search' => '2026-11', 'status' => 'with_bills']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('billing-periods/index')
                ->where('showCreateDialog', true)
                ->where('search', '2026-11')
                ->where('status', 'with_bills')
                ->has('periods.data', 1));
    }

    private function createPeriod(string $start, string $end, string $due): BillingPeriod
    {
        return BillingPeriod::create([
            'period_start' => $start,
            'period_end' => $end,
            'due_date' => $due,
        ]);
    }

    private function createBill(string $customerName, string $amount, BillingPeriod $period): Bill
    {
        $number = ++$this->counter;
        $customerType = CustomerType::firstOrCreate(['name' => 'Residential']);
        $customer = Customer::create([
            'account_number' => sprintf('ACC-%06d', $number),
            'full_name' => $customerName,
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
            'installed_at' => '2026-10-01',
            'is_active' => true,
        ]);
        $reading = MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 0,
            'current_reading' => 10,
            'consumption_kwh' => 10,
            'reading_date' => '2026-11-10',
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

        return $bill;
    }
}
