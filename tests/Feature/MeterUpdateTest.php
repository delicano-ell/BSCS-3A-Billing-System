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
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeterUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_are_forbidden_and_guests_are_redirected_from_meter_edit_routes(): void
    {
        $meter = $this->createMeter('MTR-000001');

        $this->get(route('meters.edit', $meter))->assertRedirect(route('login'));
        $this->put(route('meters.update', $meter), [])->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create());
        $this->get(route('meters.edit', $meter))->assertForbidden();
        $this->put(route('meters.update', $meter), [])->assertForbidden();
    }

    public function test_admin_can_open_edit_page_and_update_meter_number_and_customer_name(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $meter = $this->createMeter('MTR-000001');

        $this->get(route('meters.edit', $meter))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meters/edit')
                ->where('meter.meter_number', 'MTR-000001')
                ->where('meter.full_name', 'Original Customer'));

        $this->put(route('meters.update', $meter), $this->editData([
            'meter_number' => 'MTR-000002',
            'full_name' => 'Updated Customer',
        ]))->assertRedirect(route('meter-readings.index'))
            ->assertSessionHas('success', 'Meter and customer details updated successfully.');

        $this->assertDatabaseHas('meters', ['id' => $meter->id, 'meter_number' => 'MTR-000002']);
        $this->assertDatabaseHas('customers', ['id' => $meter->premise->customer_id, 'full_name' => 'Updated Customer']);
    }

    public function test_duplicate_meter_number_is_rejected_without_changing_records_and_same_number_is_allowed(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $meter = $this->createMeter('MTR-000001');
        $otherMeter = $this->createMeter('MTR-000002', 'ACC-000002');

        $this->from(route('meters.edit', $meter))
            ->put(route('meters.update', $meter), $this->editData([
                'meter_number' => $otherMeter->meter_number,
                'full_name' => 'Should Not Save',
            ]))
            ->assertRedirect(route('meters.edit', $meter))
            ->assertSessionHasErrors([
                'meter_number' => 'This meter number is already used by another meter.',
            ]);

        $this->assertDatabaseHas('meters', ['id' => $meter->id, 'meter_number' => 'MTR-000001']);
        $this->assertDatabaseHas('customers', ['id' => $meter->premise->customer_id, 'full_name' => 'Original Customer']);

        $this->put(route('meters.update', $meter), $this->editData([
            'meter_number' => 'MTR-000001',
        ]))->assertRedirect(route('meter-readings.index'));

        $this->assertDatabaseHas('meters', ['id' => $meter->id, 'meter_number' => 'MTR-000001']);
    }

    public function test_meter_and_customer_text_is_normalized_and_html_is_stripped_from_name_and_address(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $meter = $this->createMeter('MTR-000001');

        $this->put(route('meters.update', $meter), $this->editData([
            'meter_number' => '  mtr-ab12  ',
            'full_name' => '  <b>New</b>   Customer  ',
            'phone' => '  09 171-234 567  ',
            'email' => '  NEW.CUSTOMER@EXAMPLE.COM ',
            'street' => '  <i>12</i>   Main Street ',
            'barangay' => '  <span>North</span>  ',
        ]))->assertRedirect(route('meter-readings.index'));

        $this->assertDatabaseHas('meters', ['id' => $meter->id, 'meter_number' => 'MTR-AB12']);
        $this->assertDatabaseHas('customers', [
            'id' => $meter->premise->customer_id,
            'full_name' => 'New Customer',
            'phone' => '09171234567',
            'email' => 'new.customer@example.com',
        ]);
        $this->assertDatabaseHas('premises', [
            'id' => $meter->premise_id,
            'street' => '12 Main Street',
            'barangay' => 'North',
        ]);
    }

    public function test_valid_customer_phone_is_accepted_on_update(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $meter = $this->createMeter('MTR-000001');

        $this->put(route('meters.update', $meter), $this->editData([
            'phone' => '09171234567',
        ]))->assertRedirect(route('meter-readings.index'));

        $this->assertDatabaseHas('customers', [
            'id' => $meter->premise->customer_id,
            'phone' => '09171234567',
        ]);
    }

    public function test_invalid_customer_phones_are_rejected_on_update(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $meter = $this->createMeter('MTR-000001');

        foreach (['091712345678', '0917123456', '0917ABC4567', '08171234567'] as $phone) {
            $this->from(route('meters.edit', $meter))
                ->put(route('meters.update', $meter), $this->editData([
                    'phone' => $phone,
                ]))
                ->assertRedirect(route('meters.edit', $meter))
                ->assertSessionHasErrors([
                    'phone' => 'Phone number must be 11 digits and start with 09 (example: 09171234567).',
                ]);
        }

        $this->assertDatabaseHas('customers', [
            'id' => $meter->premise->customer_id,
            'phone' => null,
        ]);
    }

    public function test_editing_meter_leaves_existing_readings_and_bills_untouched(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $meter = $this->createMeter('MTR-000001');
        $reading = MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 0,
            'current_reading' => 15,
            'consumption_kwh' => 15,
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
        $bill = Bill::create([
            'customer_id' => $meter->premise->customer_id,
            'meter_reading_id' => $reading->id,
            'premise_id' => $meter->premise_id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => $rateSchedule->id,
            'previous_reading_id' => $reading->id,
            'current_reading_id' => $reading->id,
            'billing_status_id' => BillingStatus::firstOrCreate(['name' => 'Unpaid'])->id,
            'issued_at' => now(),
        ]);

        $this->put(route('meters.update', $meter), $this->editData([
            'meter_number' => 'MTR-000009',
            'full_name' => 'Updated Customer',
        ]))->assertRedirect(route('meter-readings.index'));

        $this->assertDatabaseHas('meter_readings', [
            'id' => $reading->id,
            'meter_id' => $meter->id,
            'current_reading' => 15,
        ]);
        $this->assertDatabaseHas('bills', [
            'id' => $bill->id,
            'meter_reading_id' => $reading->id,
            'customer_id' => $meter->premise->customer_id,
            'premise_id' => $meter->premise_id,
        ]);
    }

    private function createMeter(string $meterNumber, string $accountNumber = 'ACC-000001'): Meter
    {
        $customerType = CustomerType::firstOrCreate(['name' => 'Residential']);
        $customer = Customer::create([
            'account_number' => $accountNumber,
            'full_name' => 'Original Customer',
            'email' => $accountNumber.'@example.com',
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
            'meter_number' => $meterNumber,
            'installed_at' => now()->toDateString(),
            'is_active' => true,
        ]);
    }

    private function editData(array $overrides = []): array
    {
        return array_merge([
            'meter_number' => 'MTR-000001',
            'full_name' => 'Original Customer',
            'phone' => '',
            'email' => 'ACC-000001@example.com',
            'street' => '1 Main Street',
            'barangay' => 'Central',
            'city' => 'Test City',
            'province' => 'Test Province',
        ], $overrides);
    }
}
