<?php

namespace Tests\Feature;

use App\Models\CustomerType;
use App\Models\MeterReading;
use App\Services\MeterReadingService;
use App\Services\MeterService;
use App\Support\DateLimits;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MeterReadingServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_rejects_malformed_and_negative_readings_without_saving(): void
    {
        $meter = $this->createMeter();
        $service = app(MeterReadingService::class);

        foreach (['1e5', '12abc', -5] as $currentReading) {
            try {
                $service->record([
                    'meter_id' => $meter->id,
                    'current_reading' => $currentReading,
                    'reading_date' => now()->toDateString(),
                ]);
                $this->fail('Invalid current reading should be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('current_reading', $exception->errors());
            }
        }

        $this->assertSame(0, MeterReading::query()->count());
    }

    public function test_date_limit_tracks_configured_years(): void
    {
        Carbon::setTestNow('2026-11-12 12:00:00');
        config(['billing.date_limit_years' => 4]);

        $this->assertSame('2022-11-12', DateLimits::min());
        $this->assertSame('2030-11-12', DateLimits::max());
    }

    public function test_reading_service_uses_the_configured_date_limit(): void
    {
        Carbon::setTestNow('2026-11-12 12:00:00');
        $meter = $this->createMeter();
        $service = app(MeterReadingService::class);

        config(['billing.date_limit_years' => 10]);
        $reading = $service->record([
            'meter_id' => $meter->id,
            'current_reading' => '5.00',
            'reading_date' => '2022-11-12',
        ]);
        $this->assertNotNull($reading->id);

        config(['billing.date_limit_years' => 3]);

        try {
            $service->record([
                'meter_id' => $meter->id,
                'current_reading' => '6.00',
                'reading_date' => '2022-11-12',
            ]);
            $this->fail('The same date should be rejected after reducing the configured limit.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'The reading date must be within the last 10 years.',
                $exception->errors()['reading_date'][0],
            );
        }
    }

    private function createMeter()
    {
        $customerType = CustomerType::create(['name' => 'Residential']);

        return app(MeterService::class)->create([
            'full_name' => 'Reading Service Customer',
            'customer_type_id' => $customerType->id,
            'street' => '1 Main Street',
            'barangay' => 'Central',
            'city' => 'Test City',
            'province' => 'Test Province',
            'installed_at' => now()->toDateString(),
        ])['meter'];
    }
}
