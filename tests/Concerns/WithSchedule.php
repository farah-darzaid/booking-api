<?php

namespace Tests\Concerns;

use App\Models\Service;
use App\Models\WorkingHour;
use Illuminate\Support\Carbon;

/**
 * Fixed "now" (Sunday 2026-12-06 08:00, Amman) and a Sunday-Thursday 09:00-17:00 week,
 * so every test knows exactly which days are open and which slots exist.
 *
 *   Mon 2026-12-07  open       Fri 2026-12-11  closed
 *   Sun 2026-12-13  open       Sat 2026-12-12  closed
 */
trait WithSchedule
{
    protected Service $service;

    protected function setUpSchedule(int $duration = 30): void
    {
        $this->travelTo(Carbon::parse('2026-12-06 08:00:00', config('app.timezone')));

        foreach ([0, 1, 2, 3, 4] as $day) {
            WorkingHour::create(['day_of_week' => $day, 'opens_at' => '09:00', 'closes_at' => '17:00']);
        }

        $this->service = Service::factory()->create(['duration_minutes' => $duration]);
    }

    protected function book(string $startsAt, ?Service $service = null, array $overrides = [])
    {
        return $this->postJson('/api/bookings', array_merge([
            'service_id' => ($service ?? $this->service)->id,
            'starts_at' => $startsAt,
            'customer_name' => 'Sara Ahmad',
            'customer_phone' => '0791234567',
        ], $overrides));
    }
}
