<?php

namespace Database\Seeders;

use App\Models\CustomerType;
use Illuminate\Database\Seeder;

class CustomerTypeSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Residential', 'Commercial', 'Industrial'] as $name) {
            CustomerType::firstOrCreate(['name' => $name]);
        }
    }
}
