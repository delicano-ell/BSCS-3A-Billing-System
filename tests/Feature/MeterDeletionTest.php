<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Premise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeterDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_meter_without_readings_can_be_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $meter = $this->createMeter();

        $this->delete(route('meters.destroy', $meter))
            ->assertRedirect(route('meter-readings.create'));

        $this->assertDatabaseMissing('meters', ['id' => $meter->id]);
    }

    public function test_meter_with_readings_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $meter = $this->createMeter();
        MeterReading::create([
            'meter_id' => $meter->id,
            'previous_reading' => 0,
            'current_reading' => 10,
            'consumption_kwh' => 10,
            'reading_date' => now()->toDateString(),
        ]);

        $this->from(route('meter-readings.create'))
            ->delete(route('meters.destroy', $meter))
            ->assertRedirect(route('meter-readings.create'))
            ->assertSessionHasErrors('meter');

        $this->assertDatabaseHas('meters', ['id' => $meter->id]);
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

        return Meter::create([
            'premise_id' => $premise->id,
            'meter_number' => 'MTR-0000001',
            'installed_at' => now()->toDateString(),
            'is_active' => true,
        ]);
    }
}
