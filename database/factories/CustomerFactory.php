<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'account_number'   => fake()->unique()->numerify('ACC-######'),
            'full_name'        => fake()->name(),
            'email'            => fake()->unique()->safeEmail(),
            'phone'            => fake()->numerify('09#########'),
            // picks one of the types your seeder already created
            'customer_type_id' => CustomerType::query()->inRandomOrder()->value('id'),
        ];
    }
}
