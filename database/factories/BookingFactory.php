<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Booking> */
class BookingFactory extends Factory
{
    protected $model = Booking::class;

    public function definition(): array
    {
        $start = now()->addDays(2)->setTime(10, 0);

        return [
            'service_id' => Service::factory(),
            'customer_name' => fake()->name(),
            'customer_phone' => '0791234567',
            'customer_email' => fake()->safeEmail(),
            'starts_at' => $start,
            'ends_at' => $start->copy()->addMinutes(30),
            'status' => BookingStatus::Pending,
        ];
    }
}
