<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Holiday;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithSchedule;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase, WithSchedule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchedule();
    }

    public function test_a_customer_can_book_an_available_slot(): void
    {
        $response = $this->book('2026-12-07 10:00')
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.service.id', $this->service->id);

        $this->assertSame(10, strlen($response->json('data.reference')));
        $this->assertStringStartsWith('2026-12-07T10:00:00', $response->json('data.starts_at'));
        $this->assertStringStartsWith('2026-12-07T10:30:00', $response->json('data.ends_at'));
        $this->assertDatabaseHas('bookings', [
            'customer_name' => 'Sara Ahmad',
            'starts_at' => '2026-12-07 10:00:00',
            'ends_at' => '2026-12-07 10:30:00',
        ]);
    }

    public function test_iso_timestamps_with_offsets_are_converted_to_local_time(): void
    {
        // 07:00 UTC is 10:00 in Amman (UTC+3).
        $this->book('2026-12-07T07:00:00Z')->assertCreated();

        $this->assertDatabaseHas('bookings', ['starts_at' => '2026-12-07 10:00:00']);
    }

    public function test_the_same_slot_cannot_be_booked_twice(): void
    {
        $this->book('2026-12-07 10:00')->assertCreated();

        $this->book('2026-12-07 10:00', null, ['customer_name' => 'Someone Else'])
            ->assertStatus(409)
            ->assertJson(['code' => 'slot_unavailable']);

        $this->assertSame(1, Booking::count());
    }

    public function test_partially_overlapping_bookings_are_rejected(): void
    {
        $this->book('2026-12-07 10:00')->assertCreated();

        $this->book('2026-12-07 09:45')->assertStatus(409);
        $this->book('2026-12-07 10:15')->assertStatus(409);

        $this->assertSame(1, Booking::count());
    }

    public function test_back_to_back_bookings_are_allowed(): void
    {
        $this->book('2026-12-07 10:00')->assertCreated();
        $this->book('2026-12-07 10:30')->assertCreated();
        $this->book('2026-12-07 09:30')->assertCreated();
    }

    public function test_overlap_is_checked_using_each_services_own_duration(): void
    {
        $long = Service::factory()->create(['duration_minutes' => 60]);

        $this->book('2026-12-07 10:00', $long)->assertCreated(); // 10:00-11:00

        $this->book('2026-12-07 10:30')->assertStatus(409);      // 30-min service inside it
        $this->book('2026-12-07 11:00')->assertCreated();
    }

    public function test_a_cancelled_booking_frees_its_slot(): void
    {
        $reference = $this->book('2026-12-07 10:00')->json('data.reference');

        $this->postJson("/api/bookings/{$reference}/cancel")->assertOk();

        $this->book('2026-12-07 10:00')->assertCreated();
    }

    public function test_times_outside_working_hours_are_rejected(): void
    {
        $this->book('2026-12-07 08:30')->assertStatus(409);
        $this->book('2026-12-07 16:45')->assertStatus(409); // would end after closing
    }

    public function test_closed_days_and_holidays_are_rejected(): void
    {
        $this->book('2026-12-11 10:00')->assertStatus(409); // Friday

        Holiday::create(['date' => '2026-12-07']);
        $this->book('2026-12-07 10:00')->assertStatus(409);
    }

    public function test_past_times_and_times_inside_the_notice_window_are_rejected(): void
    {
        $this->book('2026-12-01 10:00')->assertStatus(409);
        $this->book('2026-12-06 08:30')->assertStatus(409); // now is 08:00, 60 min notice
    }

    public function test_times_that_are_not_on_the_slot_grid_are_rejected(): void
    {
        $this->book('2026-12-07 10:10')->assertStatus(409);
    }

    public function test_validation_errors(): void
    {
        $this->postJson('/api/bookings', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['service_id', 'starts_at', 'customer_name', 'customer_phone']);

        $this->book('2026-12-07 10:00', null, ['customer_phone' => 'abc'])
            ->assertStatus(422)->assertJsonValidationErrors('customer_phone');

        $this->book('2026-12-07 10:00', null, ['customer_email' => 'not-an-email'])
            ->assertStatus(422)->assertJsonValidationErrors('customer_email');
    }

    public function test_inactive_services_cannot_be_booked(): void
    {
        $this->service->update(['is_active' => false]);

        $this->book('2026-12-07 10:00')
            ->assertStatus(422)->assertJsonValidationErrors('service_id');
    }

    public function test_a_booking_can_be_looked_up_by_reference(): void
    {
        $reference = $this->book('2026-12-07 10:00')->json('data.reference');

        $this->getJson("/api/bookings/{$reference}")
            ->assertOk()
            ->assertJsonPath('data.reference', $reference)
            ->assertJsonMissingPath('data.id');

        $this->getJson('/api/bookings/NOPE')->assertNotFound();
    }

    public function test_customers_cannot_cancel_twice(): void
    {
        $reference = $this->book('2026-12-07 10:00')->json('data.reference');

        $this->postJson("/api/bookings/{$reference}/cancel")
            ->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->postJson("/api/bookings/{$reference}/cancel")
            ->assertStatus(422)->assertJson(['code' => 'cannot_cancel']);
    }

    public function test_customers_cannot_cancel_bookings_that_already_started(): void
    {
        $booking = Booking::factory()->create([
            'service_id' => $this->service->id,
            'starts_at' => '2026-12-05 10:00:00',
            'ends_at' => '2026-12-05 10:30:00',
            'status' => BookingStatus::Confirmed,
        ]);

        $this->postJson("/api/bookings/{$booking->reference}/cancel")
            ->assertStatus(422)->assertJson(['code' => 'cannot_cancel']);
    }
}
