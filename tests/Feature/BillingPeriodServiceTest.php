<?php

namespace Tests\Feature;

use App\Models\BillingPeriod;
use App\Services\BillingPeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BillingPeriodServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_rejects_due_dates_before_the_period_end_and_periods_longer_than_31_days(): void
    {
        Carbon::setTestNow('2026-11-01 12:00:00');
        $service = app(BillingPeriodService::class);
        $today = now();
        $endOfNextMonth = $today->copy()->addMonthNoOverflow()->endOfMonth();
        $invalidPeriods = [
            [
                'period_start' => $today->toDateString(),
                'period_end' => $today->copy()->addDays(2)->toDateString(),
                'due_date' => $today->copy()->addDay()->toDateString(),
            ],
            [
                'period_start' => $today->toDateString(),
                'period_end' => $today->copy()->addDays(32)->toDateString(),
                'due_date' => $today->copy()->addDays(32)->toDateString(),
            ],
            [
                'period_start' => $today->copy()->subDay()->toDateString(),
                'period_end' => $today->toDateString(),
                'due_date' => $today->toDateString(),
            ],
            [
                'period_start' => $today->toDateString(),
                'period_end' => $endOfNextMonth->copy()->addDay()->toDateString(),
                'due_date' => $endOfNextMonth->copy()->addDay()->toDateString(),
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

    public function test_a_billing_period_in_next_month_is_allowed(): void
    {
        Carbon::setTestNow('2026-11-29 12:00:00');

        $period = app(BillingPeriodService::class)->create([
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'due_date' => '2026-12-31',
        ]);

        $this->assertSame('2026-12-01', $period->period_start->toDateString());
        $this->assertSame('2026-12-31', $period->due_date->toDateString());
    }
}
