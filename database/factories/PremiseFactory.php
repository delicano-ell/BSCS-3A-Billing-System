<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Premise;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Premise>
 */
class PremiseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'street'      => fake()->streetName(),
            'barangay'    => 'Barangay ' . fake()->lastName(),
            'city'        => fake()->city(),
            'province'    => fake()->state(),
        ];
    }
}
