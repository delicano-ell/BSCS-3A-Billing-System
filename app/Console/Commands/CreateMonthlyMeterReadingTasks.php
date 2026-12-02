<?php

namespace App\Console\Commands;

use App\Models\Meter;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CreateMonthlyMeterReadingTasks extends Command
{
    protected $signature = 'meter-readings:create-monthly-pending';

    protected $description = 'Create pending meter-reading tasks for active meters this month';

    public function handle(): int
    {
        $monthStart = Carbon::now()->startOfMonth();
        $nextMonthStart = $monthStart->copy()->addMonthNoOverflow();
        $created = 0;

        Meter::query()
            ->where('is_active', true)
            ->whereDoesntHave('meterReadings', fn ($query) => $query
                ->where('reading_date', '>=', $monthStart->toDateString())
                ->where('reading_date', '<', $nextMonthStart->toDateString()))
            ->chunkById(100, function ($meters) use ($monthStart, &$created): void {
                foreach ($meters as $meter) {
                    $created += DB::table('meter_reading_tasks')->insertOrIgnore([
                        'meter_id' => $meter->id,
                        'reading_month' => $monthStart->toDateString(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });

        $this->info("Created {$created} pending meter-reading task(s) for ".$monthStart->format('F Y').'.');

        return self::SUCCESS;
    }
}
