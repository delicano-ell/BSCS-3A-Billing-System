<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\BillingStatus;
use App\Models\BillItem;
use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Premise;
use App\Models\RateSchedule;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaymentCreationTest extends TestCase
{
    use RefreshDatabase;

    private int $recordSequence = 0;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_tendered_amount_below_the_remaining_balance_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        [$bill, $method] = $this->createBillAndPaymentMethod();

        $this->from(route('payments.create'))
            ->post(route('payments.store'), [
                'bill_id' => $bill->id,
                'payment_method_id' => $method->id,
                'amount_tendered' => '99.99',
                'paid_at' => now()->format('Y-m-d H:i:s'),
            ])
            ->assertRedirect(route('payments.create'))
            ->assertSessionHasErrors([
                'amount_tendered' => 'Amount tendered must cover the full balance of 100.00.',
            ]);

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame('Unpaid', $bill->refresh()->billingStatus->name);
    }

    public function test_negative_or_non_numeric_tendered_amounts_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        [$bill, $method] = $this->createBillAndPaymentMethod();

        foreach (['-1', '12abc', '1e5', '10000000000.00'] as $amount) {
            $this->from(route('payments.create'))
                ->post(route('payments.store'), [
                    'bill_id' => $bill->id,
                    'payment_method_id' => $method->id,
                    'amount_tendered' => $amount,
                    'paid_at' => now()->format('Y-m-d H:i:s'),
                ])
                ->assertRedirect(route('payments.create'))
                ->assertSessionHasErrors('amount_tendered');
        }

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_payment_dates_outside_the_current_and_next_month_window_are_rejected(): void
    {
        Carbon::setTestNow('2026-11-29 12:00:00');
        $this->actingAs(User::factory()->create());
        [$bill, $method] = $this->createBillAndPaymentMethod();

        foreach ([now()->subDay(), now()->addMonthNoOverflow()->endOfMonth()->addDay()] as $date) {
            $this->from(route('payments.create'))
                ->post(route('payments.store'), [
                    'bill_id' => $bill->id,
                    'payment_method_id' => $method->id,
                    'amount_tendered' => '100.00',
                    'paid_at' => $date->format('Y-m-d H:i:s'),
                ])
                ->assertRedirect(route('payments.create'))
                ->assertSessionHasErrors('paid_at');
        }

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_payment_date_in_next_month_is_allowed(): void
    {
        Carbon::setTestNow('2026-11-29 12:00:00');
        $this->actingAs(User::factory()->create());
        [$bill, $method] = $this->createBillAndPaymentMethod();

        $this->post(route('payments.store'), [
            'bill_id' => $bill->id,
            'payment_method_id' => $method->id,
            'amount_tendered' => '100.00',
            'paid_at' => '2026-12-01 12:00:00',
        ])->assertRedirect(route('payments.receipt', Payment::query()->firstOrFail()));

        $this->assertDatabaseHas('payments', [
            'bill_id' => $bill->id,
            'paid_at' => '2026-12-01 12:00:00',
        ]);
    }

    public function test_tendered_amount_equal_to_balance_pays_bill_and_ignores_client_reference_and_user(): void
    {
        $user = User::factory()->create(['name' => 'Payment Clerk']);
        $this->actingAs($user);
        [$bill, $method] = $this->createBillAndPaymentMethod();
        $this->assertFalse((new Payment)->isFillable('received_by'));

        $this->get(route('payments.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('payments/create')
                ->where('bills.0.id', $bill->id)
                ->where('bills.0.balance', '100.00')
                ->where('paymentMethods.0.id', $method->id));

        $response = $this->post(route('payments.store'), [
            'bill_id' => $bill->id,
            'payment_method_id' => $method->id,
            'amount_tendered' => '100.00',
            'reference_no' => 'CLIENT-REFERENCE',
            'received_by' => 999999,
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ]);

        $payment = Payment::query()->firstOrFail();
        $response
            ->assertRedirect(route('payments.receipt', $payment))
            ->assertSessionHas('success', 'Payment recorded. Change: 0.00.');
        $this->assertSame('100.00', $payment->amount);
        $this->assertSame('100.00', $payment->amount_tendered);
        $this->assertSame('0.00', $payment->change_amount);
        $this->assertSame($user->id, $payment->received_by);
        $this->assertNotSame('CLIENT-REFERENCE', $payment->reference_no);
        $this->assertMatchesRegularExpression('/^PAY-\d{8}-[A-Z0-9]{6}$/', $payment->reference_no);
        $this->assertSame('Paid', $bill->refresh()->billingStatus->name);

        $this->get(route('payments.index', ['search' => $payment->reference_no]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('payments/index')
                ->where('payments.data.0.reference_no', $payment->reference_no)
                ->where('payments.data.0.received_by', 'Payment Clerk'));

        foreach (['PAY_', 'PAY%'] as $search) {
            $this->get(route('payments.index', ['search' => $search]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('payments/index')
                    ->has('payments.data', 0));
        }
    }

    public function test_only_cash_is_available_and_non_cash_payments_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        [$bill, $cashMethod] = $this->createBillAndPaymentMethod();
        $gcashMethod = PaymentMethod::create(['name' => 'GCash']);

        $this->get(route('payments.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('payments/create')
                ->has('paymentMethods', 1)
                ->where('paymentMethods.0.id', $cashMethod->id));

        $this->from(route('payments.create'))
            ->post(route('payments.store'), [
                'bill_id' => $bill->id,
                'payment_method_id' => $gcashMethod->id,
                'amount_tendered' => '100.00',
                'paid_at' => now()->format('Y-m-d H:i:s'),
            ])
            ->assertRedirect(route('payments.create'))
            ->assertSessionHasErrors('payment_method_id');

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_cash_received_by_staff_appears_in_admin_dashboard(): void
    {
        $cashier = User::factory()->create(['name' => 'Front Desk']);
        [$bill, $cashMethod] = $this->createBillAndPaymentMethod();

        $this->actingAs($cashier)
            ->post(route('payments.store'), [
                'bill_id' => $bill->id,
                'payment_method_id' => $cashMethod->id,
                'amount_tendered' => '100.00',
                'paid_at' => now()->format('Y-m-d H:i:s'),
            ])
            ->assertRedirect(route('payments.receipt', Payment::query()->firstOrFail()));

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/admin')
                ->where('summary.collected', '100.00')
                ->where('collections_by_user.0.name', 'Front Desk')
                ->where('collections_by_user.0.today_count', 1)
                ->where('collections_by_user.0.today_total', '100.00')
                ->where('payment_methods.0.method', 'Cash')
                ->where('payment_methods.0.total', '100.00'));
    }

    public function test_admin_and_staff_can_open_payment_receipts(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        [$bill, $method] = $this->createBillAndPaymentMethod();
        $this->post(route('payments.store'), [
            'bill_id' => $bill->id,
            'payment_method_id' => $method->id,
            'amount_tendered' => '120.00',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ])->assertRedirect(route('payments.receipt', Payment::query()->firstOrFail()));

        $payment = Payment::query()->firstOrFail();
        foreach ([$admin, User::factory()->create()] as $user) {
            $this->actingAs($user)
                ->get(route('payments.receipt', ['payment' => $payment, 'reprint' => 1]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('payments/receipt')
                    ->where('receipt.reference_no', $payment->reference_no)
                    ->where('receipt.amount_tendered', '120.00')
                    ->where('receipt.change_amount', '20.00')
                    ->where('receipt.customer_name', 'Test Customer 1')
                    ->where('isDuplicate', true)
                    ->missing('receipt.password')
                    ->missing('receipt.remember_token'));
        }
    }

    public function test_guest_is_redirected_to_login_from_payment_receipt(): void
    {
        $user = User::factory()->create();
        [$bill, $method] = $this->createBillAndPaymentMethod();
        $payment = new Payment([
            'bill_id' => $bill->id,
            'payment_method_id' => $method->id,
            'amount' => 100,
            'amount_tendered' => 100,
            'change_amount' => 0,
            'reference_no' => 'PAY-20261111-GUEST1',
            'paid_at' => now(),
        ]);
        $payment->received_by = $user->id;
        $payment->save();

        $this->get(route('payments.receipt', $payment))
            ->assertRedirect(route('login'));
    }

    public function test_tendered_amount_over_balance_records_applied_amount_and_change(): void
    {
        $this->actingAs(User::factory()->create());
        [$bill, $method] = $this->createBillAndPaymentMethod(360);

        $response = $this->post(route('payments.store'), [
            'bill_id' => $bill->id,
            'payment_method_id' => $method->id,
            'amount_tendered' => '400.00',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ]);
        $response->assertRedirect(route('payments.receipt', Payment::query()->firstOrFail()));

        $this->assertDatabaseHas('payments', [
            'bill_id' => $bill->id,
            'amount' => 360,
            'amount_tendered' => 400,
            'change_amount' => 40,
        ]);
        $this->assertSame('Paid', $bill->refresh()->billingStatus->name);
    }

    public function test_disconnection_and_reconnection_fee_start_on_the_fourth_day_after_due_date(): void
    {
        $this->actingAs(User::factory()->create());
        [$bill] = $this->createBillAndPaymentMethod();
        $bill->billingPeriod()->update(['due_date' => '2026-11-10']);

        Carbon::setTestNow('2026-11-10 12:00:00');
        $bill->load(['billingPeriod', 'billItems', 'payments']);
        $this->assertFalse($bill->isDisconnected());
        $this->assertFalse($bill->reconnectionFeeDue());

        foreach (['2026-11-11', '2026-11-12', '2026-11-13'] as $date) {
            Carbon::setTestNow($date.' 12:00:00');
            $bill->load(['billingPeriod', 'billItems', 'payments']);
            $this->assertSame('Overdue', $bill->status());
            $this->assertFalse($bill->isDisconnected());
            $this->assertFalse($bill->reconnectionFeeDue());
        }

        Carbon::setTestNow('2026-11-14 12:00:00');
        $bill->load(['billingPeriod', 'billItems', 'payments']);
        $this->assertSame('Overdue', $bill->status());
        $this->assertTrue($bill->isDisconnected());
        $this->assertTrue($bill->reconnectionFeeDue());
        $this->assertTrue($bill->currentReading->meter->isDisconnected());

        $this->get(route('bills.show', $bill))
            ->assertInertia(fn (Assert $page) => $page
                ->where('bill.status', 'Overdue')
                ->where('bill.is_disconnected', true));
        $this->get(route('bills.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('bills.data.0.is_disconnected', true));
        $this->get(route('meter-readings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('readings.data.0.is_disconnected', true));
    }

    public function test_disconnected_bill_payment_includes_fee_and_receipt_identifies_it(): void
    {
        Carbon::setTestNow('2026-11-14 12:00:00');
        $user = User::factory()->create();
        $this->actingAs($user);
        [$bill, $method] = $this->createBillAndPaymentMethod();
        $bill->billingPeriod()->update(['due_date' => '2026-11-10']);

        $this->get(route('payments.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('bills.0.is_disconnected', true)
                ->where('bills.0.reconnection_fee_applies', true)
                ->where('bills.0.reconnection_fee', '200.00')
                ->where('bills.0.total_due', '300.00'));

        $this->post(route('payments.store'), [
            'bill_id' => $bill->id,
            'payment_method_id' => $method->id,
            'amount_tendered' => '300.00',
            'reconnection_fee' => '0.01',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ])->assertRedirect(route('payments.receipt', Payment::query()->firstOrFail()));

        $payment = Payment::query()->firstOrFail();
        $this->assertSame('300.00', $payment->amount);
        $this->assertSame('300.00', $payment->amount_tendered);
        $this->assertSame('0.00', $payment->change_amount);
        $this->assertDatabaseHas('bill_items', [
            'bill_id' => $bill->id,
            'description' => 'Reconnection fee',
            'quantity' => 1,
            'unit_price' => '200.00',
            'amount' => '200.00',
        ]);
        $this->assertSame('Paid', $bill->refresh()->billingStatus->name);
        $this->assertFalse($bill->currentReading->meter->isDisconnected());

        $this->get(route('payments.receipt', $payment))
            ->assertInertia(fn (Assert $page) => $page
                ->where('receipt.reconnection_fee_included', true)
                ->where('receipt.reconnection_fee_amount', '200.00'));
    }

    public function test_old_balance_only_is_rejected_without_saving_a_reconnection_fee(): void
    {
        Carbon::setTestNow('2026-11-14 12:00:00');
        $this->actingAs(User::factory()->create());
        [$bill, $method] = $this->createBillAndPaymentMethod();
        $bill->billingPeriod()->update(['due_date' => '2026-11-10']);

        $this->from(route('payments.create'))
            ->post(route('payments.store'), [
                'bill_id' => $bill->id,
                'payment_method_id' => $method->id,
                'amount_tendered' => '100.00',
                'paid_at' => now()->format('Y-m-d H:i:s'),
            ])
            ->assertRedirect(route('payments.create'))
            ->assertSessionHasErrors([
                'amount_tendered' => 'Amount tendered must cover the full total due of 300.00.',
            ]);

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, BillItem::query()->where('description', 'Reconnection fee')->count());
        $this->assertSame('100.00', number_format($bill->refresh()->total(), 2, '.', ''));
    }

    public function test_tendered_amount_above_disconnected_total_calculates_change_from_new_total(): void
    {
        Carbon::setTestNow('2026-11-14 12:00:00');
        $this->actingAs(User::factory()->create());
        [$bill, $method] = $this->createBillAndPaymentMethod();
        $bill->billingPeriod()->update(['due_date' => '2026-11-10']);

        $this->post(route('payments.store'), [
            'bill_id' => $bill->id,
            'payment_method_id' => $method->id,
            'amount_tendered' => '350.00',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ])->assertRedirect(route('payments.receipt', Payment::query()->firstOrFail()));

        $this->assertDatabaseHas('payments', [
            'bill_id' => $bill->id,
            'amount' => '300.00',
            'amount_tendered' => '350.00',
            'change_amount' => '50.00',
        ]);
    }

    public function test_one_reconnection_fee_is_charged_for_two_disconnected_bills_on_the_same_meter(): void
    {
        Carbon::setTestNow('2026-11-14 12:00:00');
        $this->actingAs(User::factory()->create());
        [$firstBill, $method] = $this->createBillAndPaymentMethod();
        $firstBill->billingPeriod()->update(['due_date' => '2026-11-10']);
        $secondBill = $this->createSecondBillForMeter($firstBill);

        $this->assertTrue($firstBill->reconnectionFeeDue());
        $this->assertTrue($secondBill->reconnectionFeeDue());

        $this->post(route('payments.store'), [
            'bill_id' => $firstBill->id,
            'payment_method_id' => $method->id,
            'amount_tendered' => '300.00',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ])->assertRedirect(route('payments.receipt', Payment::query()->where('bill_id', $firstBill->id)->firstOrFail()));

        $this->assertFalse($secondBill->fresh()->reconnectionFeeDue());
        $this->post(route('payments.store'), [
            'bill_id' => $secondBill->id,
            'payment_method_id' => $method->id,
            'amount_tendered' => '100.00',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ])->assertRedirect(route('payments.receipt', Payment::query()->where('bill_id', $secondBill->id)->firstOrFail()));

        $this->assertSame(1, BillItem::query()->where('description', 'Reconnection fee')->count());
        $this->assertSame('100.00', Payment::query()->where('bill_id', $secondBill->id)->value('amount'));
    }

    public function test_fully_paid_bill_cannot_receive_another_payment(): void
    {
        $this->actingAs(User::factory()->create());
        [$bill, $method] = $this->createBillAndPaymentMethod();
        $paymentData = [
            'bill_id' => $bill->id,
            'payment_method_id' => $method->id,
            'amount_tendered' => '100.00',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ];

        $this->post(route('payments.store'), $paymentData)
            ->assertRedirect(route('payments.receipt', Payment::query()->firstOrFail()));
        $this->from(route('payments.create'))
            ->post(route('payments.store'), $paymentData)
            ->assertRedirect(route('payments.create'))
            ->assertSessionHasErrors([
                'amount_tendered' => 'This bill has no remaining balance.',
            ]);

        $this->assertSame(1, Payment::query()->count());
    }

    public function test_generated_payment_references_are_unique(): void
    {
        $this->actingAs(User::factory()->create());
        [$firstBill, $method] = $this->createBillAndPaymentMethod();
        [$secondBill] = $this->createBillAndPaymentMethod();

        foreach ([$firstBill, $secondBill] as $bill) {
            $response = $this->post(route('payments.store'), [
                'bill_id' => $bill->id,
                'payment_method_id' => $method->id,
                'amount_tendered' => '100.00',
                'paid_at' => now()->format('Y-m-d H:i:s'),
            ]);
            $response->assertRedirect(route('payments.receipt', Payment::query()->where('bill_id', $bill->id)->firstOrFail()));
        }

        $this->assertSame(2, Payment::query()->distinct('reference_no')->count('reference_no'));
    }

    public function test_payment_can_be_deleted_and_bill_balance_and_status_are_recalculated(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        [$bill, $method] = $this->createBillAndPaymentMethod();
        $payment = new Payment([
            'bill_id' => $bill->id,
            'payment_method_id' => $method->id,
            'amount' => 100,
            'amount_tendered' => 100,
            'change_amount' => 0,
            'reference_no' => 'PAY-20261111-DELETE',
            'paid_at' => now(),
        ]);
        $payment->received_by = $admin->id;
        $payment->save();
        $bill->update([
            'billing_status_id' => BillingStatus::firstOrCreate(['name' => 'Paid'])->id,
        ]);

        $this->delete(route('payments.destroy', $payment))
            ->assertRedirect(route('payments.index'));

        $this->assertDatabaseMissing('payments', ['id' => $payment->id]);
        $this->assertSame('Unpaid', $bill->refresh()->billingStatus->name);

        $this->get(route('payments.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('payments/create')
                ->where('bills.0.id', $bill->id)
                ->where('bills.0.balance', '100.00'));
    }

    public function test_payment_method_seeder_creates_only_cash(): void
    {
        (new PaymentMethodSeeder)->run();

        $this->assertDatabaseHas('payment_methods', ['name' => 'Cash']);
        $this->assertDatabaseMissing('payment_methods', ['name' => 'GCash']);
        $this->assertDatabaseMissing('payment_methods', ['name' => 'Bank Transfer']);
        $this->assertDatabaseMissing('payment_methods', ['name' => 'Check']);
    }

    public function test_migration_backfills_existing_payments_and_replaces_check_with_cash(): void
    {
        $cashier = User::factory()->create(['name' => 'Legacy Cashier']);
        $this->actingAs($cashier);
        [$bill, $cashMethod] = $this->createBillAndPaymentMethod();

        Artisan::call('migrate:reset', [
            '--path' => database_path('migrations/2026_11_11_152900_overhaul_payments_table.php'),
            '--realpath' => true,
            '--force' => true,
        ]);
        $checkMethodId = DB::table('payment_methods')->insertGetId([
            'name' => 'Check',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payments')->insert([
            'bill_id' => $bill->id,
            'payment_method_id' => $checkMethodId,
            'received_by' => 'Legacy Cashier',
            'amount' => 20,
            'reference_no' => null,
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Artisan::call('migrate', ['--force' => true]);

        $payment = DB::table('payments')->first();
        $this->assertSame((int) $cashMethod->id, (int) $payment->payment_method_id);
        $this->assertSame('20.00', number_format((float) $payment->amount_tendered, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $payment->change_amount, 2, '.', ''));
        $this->assertSame($cashier->id, (int) $payment->received_by);
        $this->assertSame('Legacy Cashier', $payment->received_by_name);
        $this->assertMatchesRegularExpression('/^PAY-\d{8}-\d{6}$/', $payment->reference_no);
        $this->assertDatabaseMissing('payment_methods', ['name' => 'Check']);
    }

    private function createBillAndPaymentMethod(int $total = 100): array
    {
        $sequence = ++$this->recordSequence;
        $customerType = CustomerType::create(['name' => 'Residential']);
        $customer = Customer::create([
            'account_number' => sprintf('ACC-%06d', $sequence),
            'full_name' => 'Test Customer '.$sequence,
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
            'current_reading' => $total,
            'consumption_kwh' => $total,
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
        $unpaid = BillingStatus::firstOrCreate(['name' => 'Unpaid']);
        $bill = Bill::create([
            'customer_id' => $customer->id,
            'meter_reading_id' => $reading->id,
            'premise_id' => $premise->id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => $rateSchedule->id,
            'previous_reading_id' => $reading->id,
            'current_reading_id' => $reading->id,
            'billing_status_id' => $unpaid->id,
            'issued_at' => now(),
        ]);
        $bill->billItems()->create([
            'description' => 'Electricity usage',
            'quantity' => 1,
            'unit_price' => $total,
            'amount' => $total,
        ]);

        return [$bill, PaymentMethod::firstOrCreate(['name' => 'Cash'])];
    }

    private function createSecondBillForMeter(Bill $firstBill): Bill
    {
        $firstReading = $firstBill->currentReading;
        $secondReading = MeterReading::create([
            'meter_id' => $firstReading->meter_id,
            'previous_reading' => $firstReading->current_reading,
            'current_reading' => (float) $firstReading->current_reading + 100,
            'consumption_kwh' => 100,
            'reading_date' => now()->toDateString(),
        ]);
        $period = BillingPeriod::create([
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'due_date' => '2026-11-10',
        ]);
        $secondBill = Bill::create([
            'customer_id' => $firstBill->customer_id,
            'meter_reading_id' => $secondReading->id,
            'premise_id' => $firstBill->premise_id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => $firstBill->rate_schedule_id,
            'previous_reading_id' => $firstReading->id,
            'current_reading_id' => $secondReading->id,
            'billing_status_id' => $firstBill->billing_status_id,
            'issued_at' => now(),
        ]);
        $secondBill->billItems()->create([
            'description' => 'Electricity usage',
            'quantity' => 1,
            'unit_price' => 100,
            'amount' => 100,
        ]);

        return $secondBill->load(['billingPeriod', 'billItems', 'payments', 'currentReading']);
    }
}
