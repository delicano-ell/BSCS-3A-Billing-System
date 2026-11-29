<?php

namespace Tests\Feature;

use App\Models\BillingPeriod;
use App\Services\BillingPeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BillingPeriodServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_rejects_due_dates_before_the_period_end_and_periods_longer_than_31_days(): void
    {
        $service = app(BillingPeriodService::class);
        $invalidPeriods = [
            [
                'period_start' => '2026-11-01',
                'period_end' => '2026-11-30',
                'due_date' => '2026-11-29',
            ],
            [
                'period_start' => '2026-11-01',
                'period_end' => '2026-12-03',
                'due_date' => '2026-12-15',
            ],
        ];

        foreach ($invalidPeriods as $data) {
            try {
                $service->create($data);
                $this->fail('Invalid billing period should be rejected.');
            } catch (ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
                $this->assertSame(0, BillingPeriod::query()->count());
            }
        }
    }
}
