<?php

namespace Database\Factories;

use App\Models\Meter;
use App\Models\MeterReading;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MeterReading>
 */
class MeterReadingFactory extends Factory
{
    public function definition(): array
    {
        $previous    = fake()->randomFloat(2, 0, 5000);
        $consumption = fake()->randomFloat(2, 20, 500);

        return [
            'meter_id'         => Meter::factory(),
            'previous_reading' => $previous,
            'current_reading'  => round($previous + $consumption, 2),
            'consumption_kwh'  => $consumption,
            'reading_date'     => fake()->dateTimeBetween('-1 month', 'now'),
        ];
    }
}
