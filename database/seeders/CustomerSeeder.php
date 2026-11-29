<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Premise;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CustomerTypeSeeder::class);

        $customerTypeIds = CustomerType::query()
            ->orderBy('id')
            ->pluck('id')
            ->all();

        for ($number = 1; $number <= 100; $number++) {
            $accountNumber = 'DEMO-CUST-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

            $customer = Customer::query()->firstOrCreate(
                ['account_number' => $accountNumber],
                [
                    'full_name' => fake()->name(),
                    'email' => fake()->unique()->safeEmail(),
                    'phone' => fake()->unique()->numerify('09#########'),
                    'customer_type_id' => $customerTypeIds[($number - 1) % count($customerTypeIds)],
                ],
            );

            $premise = Premise::query()->firstOrCreate(
                [
                    'customer_id' => $customer->id,
                    'street' => 'Demo Meter Reading '.$number,
                ],
                [
                    'barangay' => 'Demo Barangay',
                    'city' => 'Demo City',
                    'province' => 'Demo Province',
                ],
            );

            $readingDate = today()->subDays($number % 30);
            $meter = Meter::query()->firstOrCreate(
                ['meter_number' => 'DEMO-MTR-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT)],
                [
                    'premise_id' => $premise->id,
                    'installed_at' => $readingDate->copy()->subYears(2)->toDateString(),
                    'is_active' => true,
                ],
            );

            $previousReading = 1000 + ($number * 10);
            $consumption = 50 + ($number % 100);

            MeterReading::query()->firstOrCreate(
                ['meter_id' => $meter->id],
                [
                    'previous_reading' => $previousReading,
                    'current_reading' => $previousReading + $consumption,
                    'consumption_kwh' => $consumption,
                    'reading_date' => $readingDate->toDateString(),
                ],
            );
        }
    }
}
