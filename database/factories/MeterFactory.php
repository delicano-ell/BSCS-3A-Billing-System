<?php

namespace Database\Factories;

use App\Models\Premise;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<meter>
 */
class MeterFactory extends Factory
{
    public function definition(): array
    {
        return [
            'premise_id'   => Premise::factory(),
            'meter_number'     => fake()->unique()->numerify('MTR-#######'),
            'installed_at' => fake()->dateTimeBetween('-3 years', '-1 month'),
            'is_active'    => true,
        ];
    }
}
