<?php

namespace Database\Seeders;

use App\Models\RateSchedule;
use Illuminate\Database\Seeder;

class RateScheduleSeeder extends Seeder
{
    public function run(): void
{
    $rates = [
        'Residential' => [8, 10, 12, 14],
        'Commercial'  => [10, 12, 14, 16],
        'Industrial'  => [9, 11, 13, 15],
    ];

    foreach ($rates as $type => [$r1, $r2, $r3, $r4]) {
        $schedule = RateSchedule::firstOrCreate(
            ['customer_type' => $type, 'effective_from' => '2026-01-01'],
            ['effective_to' => null]
        );

        if ($schedule->wasRecentlyCreated) {
            $schedule->rateTiers()->createMany([
                ['min_kwh' => 0,   'max_kwh' => 100,  'rate_per_kwh' => $r1],
                ['min_kwh' => 101, 'max_kwh' => 200,  'rate_per_kwh' => $r2],
                ['min_kwh' => 201, 'max_kwh' => 300,  'rate_per_kwh' => $r3],
                ['min_kwh' => 301, 'max_kwh' => null, 'rate_per_kwh' => $r4],
            ]);
        }
    }
}
}
