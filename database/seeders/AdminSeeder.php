<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@example.test')],
            [
                'name' => env('ADMIN_NAME', 'Development Admin'),
                'password' => env('ADMIN_PASSWORD', 'change-me-locally'),
            ],
        );

        $admin->role = User::ROLE_ADMIN;
        $admin->save();
    }
}
