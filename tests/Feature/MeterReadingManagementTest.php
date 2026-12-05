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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeterReadingManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_unbilled_meter_readings_can_be_edited_and_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $reading = $this->createReading();

        $this->get(route('meter-readings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/index')
                ->where('readings.data.0.is_billed', false));

        $this->get(route('meter-readings.edit', $reading))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/edit')
                ->where('reading.id', $reading->id)
                ->where('reading.meter_label', 'MTR-0000001 — Test Customer')
                ->where('reading.reading_date', now()->toDateString())
                ->where('reading.previous_reading', '5.00'));

        $this->put(route('meter-readings.update', $reading), [
            'previous_reading' => '9999.99',
            'current_reading' => '42.5',
        ])->assertRedirect(route('meter-readings.index'));

        $this->assertDatabaseHas('meter_readings', [
            'id' => $reading->id,
            'previous_reading' => 5,
            'current_reading' => 42.5,
            'consumption_kwh' => 37.5,
        ]);

        $this->delete(route('meter-readings.destroy', $reading))
            ->assertRedirect(route('meter-readings.index'));

        $this->assertDatabaseMissing('meter_readings', ['id' => $reading->id]);
    }

    public function test_unbilled_update_can_change_date_without_changing_meter_or_reading_sequence(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $reading = $this->createReading();
        $originalMeterId = $reading->meter_id;
        $newDate = now()->addDay()->toDateString();
        $otherMeter = Meter::factory()->create();

        $this->put(route('meter-readings.update', $reading), [
            'meter_id' => $otherMeter->id,
            'current_reading' => '30.00',
            'reading_date' => $newDate,
        ])->assertRedirect(route('meter-readings.index'));

        $this->assertDatabaseHas('meter_readings', [
            'id' => $reading->id,
            'meter_id' => $originalMeterId,
            'previous_reading' => 5,
            'current_reading' => 30,
            'consumption_kwh' => 25,
        ]);
        $this->assertSame($newDate, $reading->fresh()->reading_date->toDateString());
    }

    public function test_unbilled_reading_date_cannot_be_changed_outside_date_limits(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $reading = $this->createReading();
        $originalDate = $reading->reading_date->toDateString();

        $this->from(route('meter-readings.edit', $reading))
            ->put(route('meter-readings.update', $reading), [
                'current_reading' => '25.00',
                'reading_date' => now()->subDay()->toDateString(),
            ])
            ->assertRedirect(route('meter-readings.edit', $reading))
            ->assertSessionHasErrors('reading_date');

        $this->assertSame($originalDate, $reading->fresh()->reading_date->toDateString());
    }

    public function test_a_submitted_previous_reading_is_ignored_on_create(): void
    {
        $this->actingAs(User::factory()->create());
        $reading = $this->createReading();

        $this->post(route('meter-readings.store'), [
            'meter_id' => $reading->meter_id,
            'previous_reading' => '9999.99',
            'current_reading' => '50.00',
            'reading_date' => now()->toDateString(),
        ])->assertRedirect(route('meter-readings.index'));

        $this->assertDatabaseHas('meter_readings', [
            'meter_id' => $reading->meter_id,
            'previous_reading' => 25,
            'current_reading' => 50,
            'consumption_kwh' => 25,
        ]);
    }

    public function test_first_and_second_readings_use_the_server_determined_previous_value(): void
    {
        $this->actingAs(User::factory()->create());
        $meter = $this->createMeter();

        $this->post(route('meter-readings.store'), [
            'meter_id' => $meter->id,
            'previous_reading' => '999.99',
            'current_reading' => '15.00',
            'reading_date' => now()->toDateString(),
        ])->assertRedirect(route('meter-readings.index'));

        $firstReading = MeterReading::query()->where('meter_id', $meter->id)->firstOrFail();
        $this->assertSame('0.00', $firstReading->previous_reading);

        $this->post(route('meter-readings.store'), [
            'meter_id' => $meter->id,
            'previous_reading' => '0.00',
            'current_reading' => '20.00',
            'reading_date' => now()->toDateString(),
        ])->assertRedirect(route('meter-readings.index'));

        $secondReading = MeterReading::query()
            ->where('meter_id', $meter->id)
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame('15.00', $secondReading->previous_reading);
        $this->assertSame('5.00', $secondReading->consumption_kwh);
    }

    public function test_first_reading_date_must_match_the_meter_installation_date(): void
    {
        $this->actingAs(User::factory()->create());
        $meter = $this->createMeter();

        $this->from(route('meter-readings.create'))
            ->post(route('meter-readings.store'), [
                'meter_id' => $meter->id,
                'current_reading' => '10.00',
                'reading_date' => now()->addDay()->toDateString(),
            ])
            ->assertRedirect(route('meter-readings.create'))
            ->assertSessionHasErrors('reading_date');

        $this->assertSame(0, MeterReading::query()->where('meter_id', $meter->id)->count());

        $this->post(route('meter-readings.store'), [
            'meter_id' => $meter->id,
            'current_reading' => '10.00',
            'reading_date' => $meter->installed_at->toDateString(),
        ])->assertRedirect(route('meter-readings.index'));

        $firstReading = MeterReading::query()->where('meter_id', $meter->id)->firstOrFail();
        $this->assertSame($meter->installed_at->toDateString(), $firstReading->reading_date->toDateString());
    }

    public function test_create_form_shows_the_meter_latest_reading(): void
    {
        $this->actingAs(User::factory()->create());
        $reading = $this->createReading();
        MeterReading::create([
            'meter_id' => $reading->meter_id,
            'previous_reading' => 25,
            'current_reading' => 40,
            'consumption_kwh' => 15,
            'reading_date' => now()->toDateString(),
        ]);

        $this->get(route('meter-readings.create', ['meter_id' => $reading->meter_id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/index')
                ->where('showCreateDialog', true)
                ->where('createForm.meters.0.last_reading', '40.00')
                ->where('createForm.meters.0.installed_at', now()->toDateString())
                ->where('createForm.meters.0.has_readings', true)
                ->where('createForm.meters.0.first_reading_date', null));
    }

    public function test_current_reading_cannot_be_lower_than_the_previous_reading(): void
    {
        $this->actingAs(User::factory()->create());
        $reading = $this->createReading();

        $this->from(route('meter-readings.create'))
            ->post(route('meter-readings.store'), [
                'meter_id' => $reading->meter_id,
                'current_reading' => '24.99',
                'reading_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('meter-readings.create'))
            ->assertSessionHasErrors([
                'current_reading' => 'Current reading cannot be lower than the previous reading (25.00).',
            ]);

        $this->assertSame(1, MeterReading::query()->where('meter_id', $reading->meter_id)->count());
    }

    public function test_a_reading_date_cannot_be_earlier_than_the_latest_reading_date(): void
    {
        $this->actingAs(User::factory()->create());
        $reading = $this->createReading();

        $this->from(route('meter-readings.create'))
            ->post(route('meter-readings.store'), [
                'meter_id' => $reading->meter_id,
                'current_reading' => '30.00',
                'reading_date' => now()->subDay()->toDateString(),
            ])
            ->assertRedirect(route('meter-readings.create'))
            ->assertSessionHasErrors('reading_date');

        $this->assertSame(1, MeterReading::query()->where('meter_id', $reading->meter_id)->count());
    }

    public function test_reading_dates_outside_the_current_and_next_month_window_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $meter = $this->createMeter();
        MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 0,
            'current_reading' => 1,
            'consumption_kwh' => 1,
            'reading_date' => now()->toDateString(),
        ]);

        foreach ([now()->subDay(), now()->addMonthNoOverflow()->endOfMonth()->addDay()] as $date) {
            $this->from(route('meter-readings.create'))
                ->post(route('meter-readings.store'), [
                    'meter_id' => $meter->id,
                    'current_reading' => '10.00',
                    'reading_date' => $date->toDateString(),
                ])
                ->assertRedirect(route('meter-readings.create'))
                ->assertSessionHasErrors('reading_date');
        }

        $this->assertSame(1, MeterReading::query()->where('meter_id', $meter->id)->count());
    }

    public function test_negative_or_non_numeric_meter_readings_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $meter = $this->createMeter();

        foreach (['-1', '12abc', '1e5', '100000000.00', '<b>12</b>'] as $value) {
            $this->from(route('meter-readings.create'))
                ->post(route('meter-readings.store'), [
                    'meter_id' => $meter->id,
                    'current_reading' => $value,
                    'reading_date' => now()->toDateString(),
                ])
                ->assertRedirect(route('meter-readings.create'))
                ->assertSessionHasErrors('current_reading');
        }

        $this->assertSame(0, MeterReading::query()->where('meter_id', $meter->id)->count());
    }

    public function test_current_reading_cannot_be_changed_when_a_later_reading_exists(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $reading = $this->createReading();
        MeterReading::create([
            'meter_id' => $reading->meter_id,
            'previous_reading' => 25,
            'current_reading' => 40,
            'consumption_kwh' => 15,
            'reading_date' => now()->toDateString(),
        ]);

        $this->from(route('meter-readings.edit', $reading))
            ->put(route('meter-readings.update', $reading), [
                'current_reading' => '26.00',
            ])
            ->assertRedirect(route('meter-readings.edit', $reading))
            ->assertSessionHasErrors([
                'current_reading' => 'Current reading cannot be changed because the next reading depends on it.',
            ]);

        $this->assertSame(25.0, (float) $reading->fresh()->current_reading);
        $this->assertSame(now()->toDateString(), $reading->fresh()->reading_date->toDateString());

        $this->put(route('meter-readings.update', $reading), [
            'current_reading' => '25.00',
        ])->assertRedirect(route('meter-readings.index'));

        $this->assertSame(25.0, (float) $reading->fresh()->current_reading);
        $this->assertSame(now()->toDateString(), $reading->fresh()->reading_date->toDateString());
    }

    public function test_meter_readings_can_be_searched_by_customer_or_meter(): void
    {
        $this->actingAs(User::factory()->create());
        $reading = $this->createReading();

        $this->get(route('meter-readings.index', ['search' => 'MTR-0000001']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/index')
                ->where('search', 'MTR-0000001')
                ->has('readings.data', 1)
                ->where('readings.data.0.id', $reading->id));
    }

    public function test_meter_readings_page_shows_summary_and_filters_by_billing_status(): void
    {
        $this->actingAs(User::factory()->create());
        $reading = $this->createReading();

        $this->get(route('meter-readings.index', ['status' => 'unbilled']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/index')
                ->where('status', 'unbilled')
                ->where('stats.totalKwh', 20)
                ->where('stats.unbilledCount', 1)
                ->where('stats.billedCount', 0)
                ->has('readings.data', 1)
                ->where('readings.data.0.id', $reading->id));

        $this->get(route('meter-readings.index', ['status' => 'billed']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/index')
                ->where('status', 'billed')
                ->has('readings.data', 0)
                ->where('stats.unbilledCount', 1));
    }

    public function test_meter_readings_can_be_exported_as_filtered_csv(): void
    {
        $this->actingAs(User::factory()->create());
        $this->createReading();

        $response = $this->get(route('meter-readings.export', ['status' => 'unbilled']));

        $response->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Test Customer', $response->streamedContent());
        $this->assertStringContainsString('Unbilled', $response->streamedContent());
    }

    public function test_meter_reading_search_wildcards_are_matched_literally(): void
    {
        $this->actingAs(User::factory()->create());
        $this->createReading();

        foreach (['MTR_0000001', 'MTR%0000001'] as $search) {
            $this->get(route('meter-readings.index', ['search' => $search]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('meter-readings/index')
                    ->where('search', $search)
                    ->has('readings.data', 0));
        }
    }

    public function test_meter_reading_search_is_trimmed_and_limited_to_one_hundred_characters(): void
    {
        $this->actingAs(User::factory()->create());
        $search = str_repeat('x', 101);

        $this->get(route('meter-readings.index', ['search' => '  '.$search.'  ']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/index')
                ->where('search', substr($search, 0, 100)));
    }

    public function test_billed_readings_can_be_edited_but_not_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $reading = $this->createReading();
        $customer = $reading->meter->premise->customer;
        $premise = $reading->meter->premise;
        $period = BillingPeriod::create([
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(),
        ]);
        $rateSchedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => now()->startOfYear()->toDateString(),
        ]);
        DB::table('rate_tiers')->insert([
            'rate_schedule_id' => $rateSchedule->id,
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => 5,
        ]);
        $status = BillingStatus::create(['name' => 'Unpaid']);

        $billId = DB::table('bills')->insertGetId([
            'customer_id' => $customer->id,
            'meter_reading_id' => $reading->id,
            'premise_id' => $premise->id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => $rateSchedule->id,
            'previous_reading_id' => $reading->id,
            'current_reading_id' => $reading->id,
            'billing_status_id' => $status->id,
            'issued_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('bill_items')->insert([
            'bill_id' => $billId,
            'description' => 'Usage',
            'quantity' => 20,
            'unit_price' => 5,
            'amount' => 100,
        ]);
        $paymentMethod = PaymentMethod::create(['name' => 'Cash']);
        $paymentId = DB::table('payments')->insertGetId([
            'bill_id' => $billId,
            'payment_method_id' => $paymentMethod->id,
            'received_by' => User::query()->firstOrFail()->id,
            'amount' => 50,
            'amount_tendered' => 50,
            'change_amount' => 0,
            'reference_no' => 'PAY-20261111-METER1',
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('meter-readings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/index')
                ->where('readings.data.0.is_billed', true));

        $this->get(route('meter-readings.index', ['status' => 'billed']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/index')
                ->where('status', 'billed')
                ->where('stats.totalKwh', 20)
                ->where('stats.billedCount', 1)
                ->where('stats.unbilledCount', 0)
                ->has('readings.data', 1)
                ->where('readings.data.0.is_billed', true));

        $this->get(route('meter-readings.edit', $reading))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/edit')
                ->where('reading.is_billed', true));

        $this->from(route('meter-readings.edit', $reading))
            ->put(route('meter-readings.update', $reading), [
                'current_reading' => '40',
                'reading_date' => now()->addDay()->toDateString(),
            ])
            ->assertRedirect(route('meter-readings.edit', $reading))
            ->assertSessionHasErrors('reading_date');

        $this->assertSame(now()->toDateString(), $reading->fresh()->reading_date->toDateString());

        $this->put(route('meter-readings.update', $reading), [
            'current_reading' => '42',
        ])
            ->assertRedirect(route('meter-readings.index'));

        $this->assertDatabaseHas('meter_readings', [
            'id' => $reading->id,
            'current_reading' => 42,
            'previous_reading' => 5,
            'consumption_kwh' => 37,
        ]);
        $this->assertDatabaseHas('bill_items', [
            'bill_id' => $billId,
            'quantity' => 37,
            'amount' => 185,
        ]);

        $this->from(route('meter-readings.index'))
            ->delete(route('meter-readings.destroy', $reading))
            ->assertRedirect(route('meter-readings.index'))
            ->assertSessionHasErrors('reading');

        $this->assertDatabaseHas('meter_readings', ['id' => $reading->id]);
        $this->assertDatabaseHas('bills', ['id' => $billId]);
        $this->assertDatabaseHas('bill_items', ['bill_id' => $billId]);
        $this->assertDatabaseHas('payments', ['id' => $paymentId]);
    }

    public function test_a_reading_used_only_as_a_bills_previous_reading_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $previousReading = $this->createReading();
        $currentReading = MeterReading::create([
            'meter_id' => $previousReading->meter_id,
            'previous_reading' => 25,
            'current_reading' => 45,
            'consumption_kwh' => 20,
            'reading_date' => now()->addDay()->toDateString(),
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
        DB::table('rate_tiers')->insert([
            'rate_schedule_id' => $rateSchedule->id,
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => 5,
        ]);
        $status = BillingStatus::create(['name' => 'Unpaid']);
        $billId = DB::table('bills')->insertGetId([
            'customer_id' => $previousReading->meter->premise->customer_id,
            'meter_reading_id' => $currentReading->id,
            'premise_id' => $previousReading->meter->premise_id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => $rateSchedule->id,
            'previous_reading_id' => $previousReading->id,
            'current_reading_id' => $currentReading->id,
            'billing_status_id' => $status->id,
            'issued_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->from(route('meter-readings.index'))
            ->delete(route('meter-readings.destroy', $previousReading))
            ->assertRedirect(route('meter-readings.index'))
            ->assertSessionHasErrors('reading');

        $this->assertDatabaseHas('meter_readings', ['id' => $previousReading->id]);
        $this->assertDatabaseHas('meter_readings', ['id' => $currentReading->id]);
        $this->assertDatabaseHas('bills', ['id' => $billId]);
    }

    public function test_billed_reading_edit_is_rejected_if_it_would_make_payments_exceed_the_new_total(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $reading = $this->createReading();
        $period = BillingPeriod::create([
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(),
        ]);
        $rateSchedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => now()->startOfYear()->toDateString(),
        ]);
        DB::table('rate_tiers')->insert([
            'rate_schedule_id' => $rateSchedule->id,
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => 5,
        ]);
        $status = BillingStatus::create(['name' => 'Unpaid']);
        $billId = DB::table('bills')->insertGetId([
            'customer_id' => $reading->meter->premise->customer_id,
            'meter_reading_id' => $reading->id,
            'premise_id' => $reading->meter->premise_id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => $rateSchedule->id,
            'previous_reading_id' => $reading->id,
            'current_reading_id' => $reading->id,
            'billing_status_id' => $status->id,
            'issued_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('bill_items')->insert([
            'bill_id' => $billId,
            'description' => 'Usage',
            'quantity' => 20,
            'unit_price' => 5,
            'amount' => 100,
        ]);
        $paymentMethod = PaymentMethod::create(['name' => 'Cash']);
        DB::table('payments')->insert([
            'bill_id' => $billId,
            'payment_method_id' => $paymentMethod->id,
            'received_by' => User::query()->firstOrFail()->id,
            'amount' => 100,
            'amount_tendered' => 100,
            'change_amount' => 0,
            'reference_no' => 'PAY-20261111-METER2',
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->from(route('meter-readings.edit', $reading))
            ->put(route('meter-readings.update', $reading), [
                'current_reading' => '20',
            ])
            ->assertRedirect(route('meter-readings.edit', $reading))
            ->assertSessionHasErrors('current_reading');

        $this->assertDatabaseHas('meter_readings', [
            'id' => $reading->id,
            'current_reading' => 25,
            'consumption_kwh' => 20,
        ]);
        $this->assertDatabaseHas('bill_items', [
            'bill_id' => $billId,
            'amount' => 100,
        ]);
    }

    public function test_editing_a_billed_reading_keeps_its_reconnection_fee_item(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $reading = $this->createReading();
        $period = BillingPeriod::create([
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'due_date' => now()->addMonth()->toDateString(),
        ]);
        $rateSchedule = RateSchedule::create([
            'customer_type' => 'Residential',
            'effective_from' => now()->startOfYear()->toDateString(),
        ]);
        DB::table('rate_tiers')->insert([
            'rate_schedule_id' => $rateSchedule->id,
            'min_kwh' => 0,
            'max_kwh' => null,
            'rate_per_kwh' => 5,
        ]);
        $status = BillingStatus::create(['name' => 'Unpaid']);
        $bill = Bill::create([
            'customer_id' => $reading->meter->premise->customer_id,
            'meter_reading_id' => $reading->id,
            'premise_id' => $reading->meter->premise_id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => $rateSchedule->id,
            'previous_reading_id' => $reading->id,
            'current_reading_id' => $reading->id,
            'billing_status_id' => $status->id,
            'issued_at' => now(),
        ]);
        $bill->billItems()->create([
            'description' => 'Usage',
            'quantity' => 20,
            'unit_price' => 5,
            'amount' => 100,
        ]);
        $fee = $bill->billItems()->make([
            'description' => 'Reconnection fee',
            'quantity' => 1,
            'unit_price' => 200,
            'amount' => 200,
        ]);
        $fee->created_at = now();
        $fee->updated_at = now();
        $fee->save();

        $this->put(route('meter-readings.update', $reading), [
            'current_reading' => '30',
        ])->assertRedirect(route('meter-readings.index'));

        $this->assertDatabaseHas('bill_items', [
            'bill_id' => $bill->id,
            'description' => 'Reconnection fee',
            'amount' => 200,
        ]);
        $this->assertDatabaseHas('bill_items', [
            'bill_id' => $bill->id,
            'description' => 'Tier 1: 0.00+ kWh',
            'amount' => 125,
        ]);
    }

    private function createReading(): MeterReading
    {
        $meter = $this->createMeter();

        return MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 5,
            'current_reading' => 25,
            'consumption_kwh' => 20,
            'reading_date' => now()->toDateString(),
        ]);
    }

    private function createMeter(): Meter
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

        return $meter;
    }
}
