<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\BillingStatus;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\RateSchedule;
use App\Models\Customer;
use App\Models\Premise;
use App\Services\MeterReadingService;
use App\Services\MeterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MeterServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_meter_with_customer_and_premise_without_http(): void
    {
        $customerType = CustomerType::create(['name' => 'Residential']);

        $created = app(MeterService::class)->create($this->meterData($customerType->id));

        $this->assertSame('ACC-000001', $created['account_number']);
        $this->assertSame('MTR-000001', $created['meter_number']);
        $this->assertDatabaseHas('customers', [
            'id' => $created['meter']->premise->customer_id,
            'account_number' => 'ACC-000001',
            'full_name' => 'Service Test Customer',
        ]);
        $this->assertDatabaseHas('premises', [
            'id' => $created['meter']->premise_id,
            'street' => '1 Main Street',
        ]);
    }

    public function test_it_updates_a_meter_customer_and_premise_without_http(): void
    {
        $customerType = CustomerType::create(['name' => 'Residential']);
        $meter = app(MeterService::class)->create($this->meterData($customerType->id))['meter'];

        app(MeterService::class)->update($meter, [
            'meter_number' => 'MTR-UPDATED',
            'full_name' => 'Updated Customer',
            'phone' => '09123456789',
            'email' => 'updated@example.com',
            'street' => '2 Main Street',
            'barangay' => 'North',
            'city' => 'New City',
            'province' => 'New Province',
        ]);

        $this->assertDatabaseHas('meters', ['id' => $meter->id, 'meter_number' => 'MTR-UPDATED']);
        $this->assertDatabaseHas('customers', [
            'id' => $meter->premise->customer_id,
            'full_name' => 'Updated Customer',
            'phone' => '09123456789',
            'email' => 'updated@example.com',
        ]);
        $this->assertDatabaseHas('premises', [
            'id' => $meter->premise_id,
            'street' => '2 Main Street',
            'barangay' => 'North',
        ]);
    }

    public function test_it_cleans_dirty_customer_and_premise_input_without_http(): void
    {
        $customerType = CustomerType::create(['name' => 'Residential']);
        $data = $this->meterData($customerType->id);
        $data['full_name'] = "  <b>Jane</b>\t  Doe \0 ";
        $data['email'] = '  JANE.DOE@EXAMPLE.TEST ';
        $data['street'] = "  1\t Main   Street  ";
        $data['barangay'] = '  <i>North</i>   District ';

        $created = app(MeterService::class)->create($data);
        $customer = Customer::query()->findOrFail($created['meter']->premise->customer_id);
        $premise = Premise::query()->findOrFail($created['meter']->premise_id);

        $this->assertSame('Jane Doe', $customer->full_name);
        $this->assertSame('jane.doe@example.test', $customer->email);
        $this->assertSame('1 Main Street', $premise->street);
        $this->assertSame('North District', $premise->barangay);
    }

    public function test_it_rejects_invalid_meter_input_without_saving_any_records(): void
    {
        $customerType = CustomerType::create(['name' => 'Residential']);
        $validData = $this->meterData($customerType->id);
        $invalidInputs = [
            'phone' => ['phone' => 'not-a-phone'],
            'name' => ['full_name' => str_repeat('a', 256)],
            'customer_type' => ['customer_type_id' => 999999],
        ];

        foreach ($invalidInputs as $field => $overrides) {
            $before = [
                Customer::query()->count(),
                Premise::query()->count(),
                Meter::query()->count(),
            ];

            try {
                app(MeterService::class)->create(array_merge($validData, $overrides));
                $this->fail("Invalid meter {$field} input should be rejected.");
            } catch (ValidationException) {
                $this->assertSame($before, [
                    Customer::query()->count(),
                    Premise::query()->count(),
                    Meter::query()->count(),
                ]);
            }
        }
    }

    public function test_duplicate_meter_number_is_a_validation_error(): void
    {
        $customerType = CustomerType::create(['name' => 'Residential']);
        $service = app(MeterService::class);
        $meter = $service->create($this->meterData($customerType->id))['meter'];
        $otherMeter = $service->create($this->meterData($customerType->id))['meter'];
        $data = $this->updateData('MTR-DUPLICATE');
        $otherMeter->update(['meter_number' => $data['meter_number']]);

        try {
            $service->update($meter, $data);
            $this->fail('A duplicate meter number should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'This meter number is already used by another meter.',
                $exception->errors()['meter_number'][0],
            );
        }
    }

    public function test_database_meter_number_collision_is_a_validation_error(): void
    {
        $customerType = CustomerType::create(['name' => 'Residential']);
        $service = app(MeterService::class);
        $meter = $service->create($this->meterData($customerType->id))['meter'];
        DB::statement(
            "CREATE TRIGGER reject_meter_number_collision BEFORE UPDATE OF meter_number ON meters "
            ."WHEN NEW.meter_number = 'MTR-RACE' BEGIN "
            ."SELECT RAISE(ABORT, 'UNIQUE constraint failed: meters.meter_number'); END",
        );

        try {
            $service->update($meter, $this->updateData('MTR-RACE'));
            $this->fail('A database uniqueness collision should be translated to validation.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'This meter number is already used by another meter.',
                $exception->errors()['meter_number'][0],
            );
        } finally {
            DB::statement('DROP TRIGGER reject_meter_number_collision');
        }

        $this->assertDatabaseMissing('meters', ['meter_number' => 'MTR-RACE']);
    }

    public function test_record_uses_the_previous_reading_saved_by_the_server(): void
    {
        $meter = $this->createMeter();
        MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 5,
            'current_reading' => 25,
            'consumption_kwh' => 20,
            'reading_date' => now()->subDay()->toDateString(),
        ]);

        $reading = app(MeterReadingService::class)->record([
            'meter_id' => $meter->id,
            'current_reading' => '30.00',
            'reading_date' => now()->toDateString(),
        ]);

        $this->assertSame('25.00', $reading->previous_reading);
        $this->assertSame('30.00', $reading->current_reading);
        $this->assertSame('5.00', $reading->consumption_kwh);
    }

    public function test_record_rejects_a_current_reading_below_the_server_previous_reading(): void
    {
        $meter = $this->createMeter();
        MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 5,
            'current_reading' => 25,
            'consumption_kwh' => 20,
            'reading_date' => now()->subDay()->toDateString(),
        ]);

        try {
            app(MeterReadingService::class)->record([
                'meter_id' => $meter->id,
                'current_reading' => '24.99',
                'reading_date' => now()->toDateString(),
            ]);
            $this->fail('A current reading below the previous reading should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame([
                'current_reading' => ['Current reading cannot be lower than the previous reading (25.00).'],
            ], $exception->errors());
        }

        $this->assertSame(1, MeterReading::query()->where('meter_id', $meter->id)->count());
    }

    public function test_delete_rejects_a_reading_that_is_used_by_a_bill(): void
    {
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
        $bill = Bill::create([
            'customer_id' => $reading->meter->premise->customer_id,
            'meter_reading_id' => $reading->id,
            'premise_id' => $reading->meter->premise_id,
            'billing_period_id' => $period->id,
            'rate_schedule_id' => $rateSchedule->id,
            'previous_reading_id' => $reading->id,
            'current_reading_id' => $reading->id,
            'billing_status_id' => BillingStatus::firstOrCreate(['name' => 'Unpaid'])->id,
            'issued_at' => now(),
        ]);

        try {
            app(MeterReadingService::class)->delete($reading);
            $this->fail('A reading used by a bill should not be deleted.');
        } catch (ValidationException $exception) {
            $this->assertSame([
                'reading' => ['This reading is already used by a bill and cannot be deleted.'],
            ], $exception->errors());
        }

        $this->assertDatabaseHas('meter_readings', ['id' => $reading->id]);
        $this->assertDatabaseHas('bills', ['id' => $bill->id]);
    }

    private function createMeter(): Meter
    {
        $customerType = CustomerType::create(['name' => 'Residential']);

        return app(MeterService::class)->create($this->meterData($customerType->id))['meter'];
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

    private function meterData(int $customerTypeId): array
    {
        return [
            'full_name' => 'Service Test Customer',
            'customer_type_id' => $customerTypeId,
            'street' => '1 Main Street',
            'barangay' => 'Central',
            'city' => 'Test City',
            'province' => 'Test Province',
            'installed_at' => now()->toDateString(),
        ];
    }

    private function updateData(string $meterNumber): array
    {
        return [
            'meter_number' => $meterNumber,
            'full_name' => 'Updated Service Customer',
            'street' => '2 Main Street',
            'barangay' => 'North',
            'city' => 'New City',
            'province' => 'New Province',
        ];
    }
}
