<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AdminSeeder::class,
            CustomerTypeSeeder::class,
            RateScheduleSeeder::class,
            BillingStatusSeeder::class,
            PaymentMethodSeeder::class,
        ]);
    }
}
