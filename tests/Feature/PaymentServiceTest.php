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
use App\Services\PaymentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $billSequence = 0;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_records_a_payment_and_calculates_change_without_http(): void
    {
        [$bill, $method, $cashier] = $this->createBill();

        $payment = app(PaymentService::class)->record($bill, [
            'payment_method_id' => $method->id,
            'amount_tendered' => '125.00',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ], $cashier);

        $this->assertSame('100.00', $payment->amount);
        $this->assertSame('125.00', $payment->amount_tendered);
        $this->assertSame('25.00', $payment->change_amount);
        $this->assertSame($cashier->id, $payment->received_by);
    }

    public function test_it_rejects_an_under_tender_without_http(): void
    {
        [$bill, $method, $cashier] = $this->createBill();

        try {
            app(PaymentService::class)->record($bill->id, [
                'payment_method_id' => $method->id,
                'amount_tendered' => '99.99',
                'paid_at' => now()->format('Y-m-d H:i:s'),
            ], $cashier);
            $this->fail('An under-tender should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame([
                'amount_tendered' => ['Amount tendered must cover the full balance of 100.00.'],
            ], $exception->errors());
        }

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_it_rejects_invalid_payment_input_without_saving(): void
    {
        [$bill, $method, $cashier] = $this->createBill();
        $service = app(PaymentService::class);
        $invalidPayments = [
            ['payment_method_id' => 999999, 'amount_tendered' => '100.00', 'paid_at' => now()->format('Y-m-d H:i:s')],
            ['payment_method_id' => $method->id, 'amount_tendered' => '-5', 'paid_at' => now()->format('Y-m-d H:i:s')],
            ['payment_method_id' => $method->id, 'amount_tendered' => '100.00', 'paid_at' => '2026-02-30 12:00:00'],
            [
                'payment_method_id' => $method->id,
                'amount_tendered' => '100.00',
                'paid_at' => now()->subYears(20)->format('Y-m-d H:i:s'),
            ],
        ];

        foreach ($invalidPayments as $data) {
            try {
                $service->record($bill, $data, $cashier);
                $this->fail('Invalid payment input should be rejected.');
            } catch (ValidationException) {
                $this->assertSame(0, $bill->payments()->count());
            }
        }

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_delete_recalculates_the_bill_status(): void
    {
        [$bill, $method, $cashier] = $this->createBill();
        $service = app(PaymentService::class);
        $payment = $service->record($bill, [
            'payment_method_id' => $method->id,
            'amount_tendered' => '100.00',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ], $cashier);

        $this->assertSame('Paid', $bill->refresh()->billingStatus->name);

        $service->delete($payment);

        $this->assertDatabaseMissing('payments', ['id' => $payment->id]);
        $this->assertSame('Unpaid', $bill->refresh()->billingStatus->name);
    }

    public function test_payable_bills_omits_paid_bills_and_lists_outstanding_and_disconnected_bills(): void
    {
        Carbon::setTestNow('2026-11-14 12:00:00');
        config(['billing.reconnection_fee' => 200]);
        $service = app(PaymentService::class);
        [$unpaidBill] = $this->createBill();
        [$disconnectedBill] = $this->createBill();
        [$paidBill, $paidMethod, $cashier] = $this->createBill();
        $disconnectedBill->billingPeriod()->update(['due_date' => '2026-11-10']);
        $service->record($paidBill, [
            'payment_method_id' => $paidMethod->id,
            'amount_tendered' => '100.00',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ], $cashier);

        $payableBills = $service->payableBills();
        $payableIds = array_column($payableBills, 'id');
        $disconnected = collect($payableBills)->firstWhere('id', $disconnectedBill->id);

        $this->assertContains($unpaidBill->id, $payableIds);
        $this->assertNotContains($paidBill->id, $payableIds);
        $this->assertNotNull($disconnected);
        $this->assertTrue($disconnected['is_disconnected']);
        $this->assertTrue($disconnected['reconnection_fee_applies']);
        $this->assertSame('200.00', $disconnected['reconnection_fee']);
        $this->assertSame('300.00', $disconnected['total_due']);
        $this->assertSame('#'.$unpaidBill->id.' — Service Test Customer 1 — balance due: 100.00', collect($payableBills)->firstWhere('id', $unpaidBill->id)['label']);
    }

    private function createBill(): array
    {
        $sequence = ++$this->billSequence;
        $cashier = User::factory()->create();
        $customerType = CustomerType::create(['name' => 'Residential']);
        $customer = Customer::create([
            'account_number' => sprintf('ACC-%06d', $sequence),
            'full_name' => 'Service Test Customer '.$sequence,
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
            'current_reading' => 100,
            'consumption_kwh' => 100,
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
        $status = BillingStatus::firstOrCreate(['name' => 'Unpaid']);
        $bill = Bill::create([
            'customer_id' => $customer->id,
            'meter_reading_id' => $reading->id,
            'premise_id' => $premise->id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => $rateSchedule->id,
            'previous_reading_id' => $reading->id,
            'current_reading_id' => $reading->id,
            'billing_status_id' => $status->id,
            'issued_at' => now(),
        ]);
        $bill->billItems()->create([
            'description' => 'Electricity usage',
            'quantity' => 1,
            'unit_price' => 100,
            'amount' => 100,
        ]);

        return [$bill, PaymentMethod::firstOrCreate(['name' => 'Cash']), $cashier];
    }
}
