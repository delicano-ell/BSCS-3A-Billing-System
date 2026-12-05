<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\Premise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeterCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_create_a_meter_and_continue_to_record_its_reading(): void
    {
        $this->actingAs(User::factory()->create());

        $customerType = CustomerType::create(['name' => 'Residential']);

        $this->get('/meters/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/index')
                ->where('createMeterForm.customerTypes.0.name', 'Residential')
                ->where('createMeterForm.meterNumber', 'MTR-000001')
                ->where('showCreateMeterDialog', true));

        $this->post('/meters', [
            'full_name' => 'Test Customer',
            'email' => 'customer@example.com',
            'phone' => '09123456789',
            'customer_type_id' => $customerType->id,
            'street' => '1 Main Street',
            'barangay' => 'Central',
            'city' => 'Test City',
            'province' => 'Test Province',
            'installed_at' => now()->toDateString(),
        ])->assertRedirect(route('meter-readings.create', ['meter_id' => 1]));

        $meterId = Meter::query()->value('id');

        $this->assertDatabaseHas('meters', [
            'premise_id' => Premise::query()->value('id'),
            'meter_number' => 'MTR-000001',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('customers', [
            'account_number' => 'ACC-000001',
            'full_name' => 'Test Customer',
            'email' => 'customer@example.com',
            'phone' => '09123456789',
            'customer_type_id' => $customerType->id,
        ]);
        $this->assertDatabaseHas('premises', [
            'customer_id' => Customer::query()->value('id'),
            'street' => '1 Main Street',
            'barangay' => 'Central',
            'city' => 'Test City',
            'province' => 'Test Province',
        ]);

        $this->get(route('meter-readings.create', ['meter_id' => $meterId]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/index')
                ->where('createForm.selectedMeterId', $meterId)
                ->where('success', 'Meter created: MTR-000001. Customer account number: ACC-000001')
                ->where('createForm.meters.0.label', 'MTR-000001 — Test Customer')
                ->where('createForm.meters.0.installed_at', now()->toDateString())
                ->where('createForm.meters.0.has_readings', false)
                ->where('createForm.meters.0.first_reading_date', now()->toDateString()));

        $this->post('/meter-readings', [
            'meter_id' => $meterId,
            'previous_reading' => '0',
            'current_reading' => '25',
            'reading_date' => now()->toDateString(),
        ])->assertRedirect(route('meter-readings.index'));

        $this->assertDatabaseHas('meter_readings', [
            'meter_id' => $meterId,
            'previous_reading' => 0,
            'current_reading' => 25,
            'consumption_kwh' => 25,
        ]);
    }

    public function test_new_meters_receive_unique_increasing_numbers(): void
    {
        $this->actingAs(User::factory()->create());
        $customerType = CustomerType::create(['name' => 'Residential']);

        $this->post('/meters', $this->meterData($customerType->id, 1))
            ->assertRedirect(route('meter-readings.create', ['meter_id' => 1]));
        $this->post('/meters', $this->meterData($customerType->id, 2))
            ->assertRedirect(route('meter-readings.create', ['meter_id' => 2]));

        $this->assertSame(
            ['ACC-000001', 'ACC-000002'],
            Customer::query()->orderBy('id')->pluck('account_number')->all(),
        );
        $this->assertSame(
            ['MTR-000001', 'MTR-000002'],
            Meter::query()->orderBy('id')->pluck('meter_number')->all(),
        );
    }

    public function test_account_number_sent_with_meter_creation_is_ignored(): void
    {
        $this->actingAs(User::factory()->create());
        $customerType = CustomerType::create(['name' => 'Residential']);
        $data = $this->meterData($customerType->id, 1);
        $data['account_number'] = 'ATTACKER-CHOSEN';

        $this->post('/meters', $data)
            ->assertRedirect(route('meter-readings.create', ['meter_id' => 1]));

        $this->assertDatabaseHas('customers', ['account_number' => 'ACC-000001']);
        $this->assertDatabaseMissing('customers', ['account_number' => 'ATTACKER-CHOSEN']);
    }

    public function test_meter_number_sent_with_meter_creation_is_ignored(): void
    {
        $this->actingAs(User::factory()->create());
        $customerType = CustomerType::create(['name' => 'Residential']);
        $data = $this->meterData($customerType->id, 1);
        $data['meter_number'] = 'MTR-999999';

        $this->post(route('meters.store'), $data)
            ->assertRedirect(route('meter-readings.create', ['meter_id' => 1]));

        $this->assertDatabaseHas('meters', ['meter_number' => 'MTR-000001']);
        $this->assertDatabaseMissing('meters', ['meter_number' => 'MTR-999999']);
    }

    public function test_meter_number_generation_counts_old_numeric_numbers_and_ignores_other_prefixes(): void
    {
        $this->actingAs(User::factory()->create());
        CustomerType::create(['name' => 'Residential']);
        Meter::factory()->create(['meter_number' => 'MTR-001']);
        Meter::factory()->create(['meter_number' => 'MTR-003']);
        Meter::factory()->create(['meter_number' => 'DEMO-MTR-0090']);
        $customerType = CustomerType::query()->firstOrFail();

        $this->post(route('meters.store'), $this->meterData($customerType->id, 1))
            ->assertRedirect(route('meter-readings.create', ['meter_id' => 4]));

        $this->assertDatabaseHas('meters', ['meter_number' => 'MTR-000004']);
    }

    public function test_meter_creation_normalizes_free_text_and_rejects_long_names(): void
    {
        $this->actingAs(User::factory()->create());
        $customerType = CustomerType::create(['name' => 'Residential']);

        $data = $this->meterData($customerType->id, 1);
        $data['full_name'] = '  <b>Test</b>   Customer  ';
        $data['street'] = '  <i>1</i>   Main Street  ';

        $this->post(route('meters.store'), $data)
            ->assertRedirect(route('meter-readings.create', ['meter_id' => 1]));

        $this->assertDatabaseHas('customers', ['full_name' => 'Test Customer']);
        $this->assertDatabaseHas('premises', ['street' => '1 Main Street']);

        $data['full_name'] = str_repeat('A', 256);

        $this->from(route('meters.create'))
            ->post(route('meters.store'), $data)
            ->assertRedirect(route('meters.create'))
            ->assertSessionHasErrors('full_name');

        $this->assertSame(1, Customer::query()->count());
    }

    public function test_valid_customer_phone_is_normalized_and_saved_on_create(): void
    {
        $this->actingAs(User::factory()->create());
        $customerType = CustomerType::create(['name' => 'Residential']);
        $data = $this->meterData($customerType->id, 1);
        $data['phone'] = '09 171-234 567';

        $this->post(route('meters.store'), $data)
            ->assertRedirect(route('meter-readings.create', ['meter_id' => 1]));

        $this->assertDatabaseHas('customers', [
            'full_name' => 'Test Customer 1',
            'phone' => '09171234567',
        ]);
    }

    public function test_invalid_customer_phones_are_rejected_on_create(): void
    {
        $this->actingAs(User::factory()->create());
        $customerType = CustomerType::create(['name' => 'Residential']);

        foreach (['091712345678', '0917123456', '0917ABC4567', '08171234567'] as $index => $phone) {
            $data = $this->meterData($customerType->id, $index + 1);
            $data['phone'] = $phone;

            $this->from(route('meters.create'))
                ->post(route('meters.store'), $data)
                ->assertRedirect(route('meters.create'))
                ->assertSessionHasErrors([
                    'phone' => 'Phone number must be 11 digits and start with 09 (example: 09171234567).',
                ]);
        }

        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(0, Meter::query()->count());
    }

    public function test_meter_installation_dates_outside_the_current_and_next_month_window_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $customerType = CustomerType::create(['name' => 'Residential']);

        foreach ([now()->subDay(), now()->addMonthNoOverflow()->endOfMonth()->addDay()] as $date) {
            $data = $this->meterData($customerType->id, 1);
            $data['installed_at'] = $date->toDateString();

            $this->from(route('meters.create'))
                ->post(route('meters.store'), $data)
                ->assertRedirect(route('meters.create'))
                ->assertSessionHasErrors('installed_at');
        }

        $this->assertSame(0, Meter::query()->count());
    }

    public function test_demo_customer_accounts_do_not_affect_generated_account_numbers(): void
    {
        $this->actingAs(User::factory()->create());
        $customerType = CustomerType::create(['name' => 'Residential']);
        Customer::create([
            'account_number' => 'DEMO-CUST-999999',
            'full_name' => 'Demo Customer',
            'customer_type_id' => $customerType->id,
        ]);

        $this->post('/meters', $this->meterData($customerType->id, 1))
            ->assertRedirect(route('meter-readings.create', ['meter_id' => 1]));

        $this->assertDatabaseHas('customers', ['account_number' => 'ACC-000001']);
    }

    private function meterData(int $customerTypeId, int $sequence): array
    {
        return [
            'full_name' => 'Test Customer '.$sequence,
            'customer_type_id' => $customerTypeId,
            'street' => '1 Main Street',
            'barangay' => 'Central',
            'city' => 'Test City',
            'province' => 'Test Province',
            'installed_at' => now()->toDateString(),
        ];
    }
}
