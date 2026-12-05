<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\MeterReadingTask;
use App\Models\Premise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MonthlyMeterReadingTasksTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_command_creates_one_pending_task_for_each_active_meter_without_a_reading(): void
    {
        $meter = $this->createMeter();
        $inactiveMeter = $this->createMeter(['is_active' => false]);
        $alreadyReadMeter = $this->createMeter();
        MeterReading::factory()->create([
            'meter_id' => $alreadyReadMeter->id,
            'reading_date' => now()->toDateString(),
        ]);

        $this->artisan('meter-readings:create-monthly-pending')->assertSuccessful();
        $this->artisan('meter-readings:create-monthly-pending')->assertSuccessful();

        $this->assertDatabaseHas('meter_reading_tasks', [
            'meter_id' => $meter->id,
            'reading_month' => now()->startOfMonth()->toDateString(),
            'completed_reading_id' => null,
        ]);
        $this->assertDatabaseMissing('meter_reading_tasks', ['meter_id' => $inactiveMeter->id]);
        $this->assertDatabaseMissing('meter_reading_tasks', ['meter_id' => $alreadyReadMeter->id]);
        $this->assertDatabaseCount('meter_reading_tasks', 1);
    }

    public function test_recording_a_pending_reading_completes_its_monthly_task(): void
    {
        $this->actingAs(User::factory()->create());
        $meter = $this->createMeter();

        $this->artisan('meter-readings:create-monthly-pending')->assertSuccessful();
        $task = MeterReadingTask::query()->where('meter_id', $meter->id)->firstOrFail();

        $this->get(route('meter-readings.create', [
            'meter_id' => $meter->id,
            'task_id' => $task->id,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('meter-readings/index')
                ->where('createForm.selectedTaskId', $task->id));

        $this->post(route('meter-readings.store'), [
            'meter_id' => $meter->id,
            'task_id' => $task->id,
            'current_reading' => '125.50',
            'reading_date' => now()->toDateString(),
        ])->assertRedirect(route('meter-readings.index'));

        $reading = MeterReading::query()->firstOrFail();
        $this->assertDatabaseHas('meter_reading_tasks', [
            'id' => $task->id,
            'completed_reading_id' => $reading->id,
        ]);
        $this->assertDatabaseCount('meter_readings', 1);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createMeter(array $attributes = []): Meter
    {
        $customerType = CustomerType::query()->firstOrCreate(['name' => 'Residential']);
        $customer = Customer::factory()->create(['customer_type_id' => $customerType->id]);
        $premise = Premise::create([
            'customer_id' => $customer->id,
            'street' => '1 Main Street',
            'barangay' => 'Central',
            'city' => 'Test City',
            'province' => 'Test Province',
        ]);

        return Meter::factory()->create(array_merge(['premise_id' => $premise->id], $attributes));
    }
}
