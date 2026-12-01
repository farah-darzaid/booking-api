<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\User;
use App\Models\WorkingHour;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Development owner account. Override with ADMIN_EMAIL / ADMIN_PASSWORD.
        User::updateOrCreate(
            ['email' => config('booking.admin_email')],
            ['name' => 'Owner', 'password' => config('booking.admin_password')]
        );

        if (Service::count() === 0) {
            Service::insert([
                ['name' => 'Quick check', 'description' => 'Short follow-up visit', 'duration_minutes' => 15, 'price' => 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
                ['name' => 'Consultation', 'description' => 'Standard 30-minute appointment', 'duration_minutes' => 30, 'price' => 20, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
                ['name' => 'Full session', 'description' => 'Extended 60-minute appointment', 'duration_minutes' => 60, 'price' => 35, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }

        if (WorkingHour::count() === 0) {
            // Sunday to Thursday, 09:00-17:00 (Jordan working week).
            foreach ([0, 1, 2, 3, 4] as $day) {
                WorkingHour::create(['day_of_week' => $day, 'opens_at' => '09:00', 'closes_at' => '17:00']);
            }
        }
    }
}
