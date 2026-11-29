<?php

namespace Database\Seeders;

use App\Models\BillingStatus;
use Illuminate\Database\Seeder;

class BillingStatusSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Unpaid', 'Partially Paid', 'Paid', 'Overdue'] as $name) {
            BillingStatus::firstOrCreate(['name' => $name]);
        }
    }
}
