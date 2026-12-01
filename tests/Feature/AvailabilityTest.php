<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Holiday;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WithSchedule;
use Tests\TestCase;

class AvailabilityTest extends TestCase
{
    use RefreshDatabase, WithSchedule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchedule();
    }

    private function times(string $date, ?Service $service = null): array
    {
        $service ??= $this->service;

        return collect($this->getJson("/api/services/{$service->id}/availability?date={$date}")
            ->assertOk()
            ->json('slots'))->pluck('time')->all();
    }

    public function test_open_day_lists_every_slot_that_fits_before_closing(): void
    {
        $times = $this->times('2026-12-07');

        $this->assertCount(31, $times);
        $this->assertSame('09:00', $times[0]);
        $this->assertSame('16:30', end($times));
    }

    public function test_longer_services_have_fewer_slots(): void
    {
        $long = Service::factory()->create(['duration_minutes' => 60]);

        $times = $this->times('2026-12-07', $long);

        $this->assertSame('16:00', end($times));
    }

    public function test_weekend_is_closed(): void
    {
        $this->getJson("/api/services/{$this->service->id}/availability?date=2026-12-11")
            ->assertOk()
            ->assertJson(['closed_reason' => 'closed', 'slots' => []]);
    }

    public function test_holiday_is_closed_even_on_a_working_day(): void
    {
        Holiday::create(['date' => '2026-12-07', 'reason' => 'Public holiday']);

        $this->getJson("/api/services/{$this->service->id}/availability?date=2026-12-07")
            ->assertOk()
            ->assertJson(['closed_reason' => 'holiday', 'slots' => []]);
    }

    public function test_existing_bookings_remove_every_overlapping_slot(): void
    {
        Booking::factory()->create([
            'service_id' => $this->service->id,
            'starts_at' => '2026-12-07 10:00:00',
            'ends_at' => '2026-12-07 10:30:00',
            'status' => BookingStatus::Confirmed,
        ]);

        $times = $this->times('2026-12-07');

        $this->assertNotContains('09:45', $times); // 09:45-10:15 overlaps
        $this->assertNotContains('10:00', $times);
        $this->assertNotContains('10:15', $times);
        $this->assertContains('09:30', $times);    // ends exactly when the booking starts
        $this->assertContains('10:30', $times);    // starts exactly when it ends
    }

    public function test_cancelled_bookings_do_not_block_slots(): void
    {
        Booking::factory()->create([
            'service_id' => $this->service->id,
            'starts_at' => '2026-12-07 10:00:00',
            'ends_at' => '2026-12-07 10:30:00',
            'status' => BookingStatus::Cancelled,
        ]);

        $this->assertContains('10:00', $this->times('2026-12-07'));
    }

    public function test_slots_inside_the_minimum_notice_window_are_hidden(): void
    {
        // Now is 08:00 on Sunday; with 60 minutes notice the first slot is 09:00.
        $this->assertSame('09:00', $this->times('2026-12-06')[0]);

        $this->travelTo(Carbon::parse('2026-12-06 12:00:00', config('app.timezone')));

        $this->assertSame('13:00', $this->times('2026-12-06')[0]);
    }

    public function test_past_dates_have_no_slots(): void
    {
        $this->assertSame([], $this->times('2026-12-01'));
    }

    public function test_dates_beyond_the_booking_window_have_no_slots(): void
    {
        $this->assertSame([], $this->times('2027-06-06'));
    }

    public function test_date_is_required_and_validated(): void
    {
        $this->getJson("/api/services/{$this->service->id}/availability")
            ->assertStatus(422)->assertJsonValidationErrors('date');

        $this->getJson("/api/services/{$this->service->id}/availability?date=07-12-2026")
            ->assertStatus(422)->assertJsonValidationErrors('date');
    }

    public function test_inactive_services_are_not_found(): void
    {
        $this->service->update(['is_active' => false]);

        $this->getJson("/api/services/{$this->service->id}/availability?date=2026-12-07")
            ->assertNotFound();
    }
}
