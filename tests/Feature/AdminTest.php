<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Holiday;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\WithSchedule;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase, WithSchedule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchedule();
        Sanctum::actingAs(User::factory()->create());
    }

    // ---- services ---------------------------------------------------

    public function test_owner_can_create_update_and_delete_a_service(): void
    {
        $id = $this->postJson('/api/admin/services', [
            'name' => 'Deep clean', 'duration_minutes' => 45, 'price' => 40,
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/admin/services/{$id}", ['price' => 45])
            ->assertOk()->assertJsonPath('data.price', 45);

        $this->deleteJson("/api/admin/services/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('services', ['id' => $id]);
    }

    public function test_service_validation(): void
    {
        $this->postJson('/api/admin/services', ['name' => 'X', 'duration_minutes' => 1, 'price' => -5])
            ->assertStatus(422)->assertJsonValidationErrors(['duration_minutes', 'price']);
    }

    public function test_deactivated_services_disappear_from_the_public_list(): void
    {
        $this->getJson('/api/services')->assertJsonCount(1, 'data');

        $this->patchJson("/api/admin/services/{$this->service->id}", ['is_active' => false])->assertOk();

        $this->getJson('/api/services')->assertJsonCount(0, 'data');
        $this->getJson('/api/admin/services')->assertJsonCount(1, 'data');
    }

    public function test_a_service_with_bookings_cannot_be_deleted(): void
    {
        Booking::factory()->create(['service_id' => $this->service->id]);

        $this->deleteJson("/api/admin/services/{$this->service->id}")
            ->assertStatus(409)->assertJson(['code' => 'service_has_bookings']);
    }

    // ---- working hours ----------------------------------------------

    public function test_owner_can_replace_the_weekly_schedule(): void
    {
        $this->putJson('/api/admin/working-hours', ['hours' => [
            ['day_of_week' => 6, 'opens_at' => '10:00', 'closes_at' => '14:00'],
        ]])->assertOk()->assertJsonCount(1, 'data');

        // Saturday 2026-12-12 is now open, Monday is closed.
        $this->getJson("/api/services/{$this->service->id}/availability?date=2026-12-12")
            ->assertJsonPath('slots.0.time', '10:00');
        $this->getJson("/api/services/{$this->service->id}/availability?date=2026-12-07")
            ->assertJson(['closed_reason' => 'closed']);
    }

    public function test_working_hours_validation(): void
    {
        $this->putJson('/api/admin/working-hours', ['hours' => [
            ['day_of_week' => 1, 'opens_at' => '17:00', 'closes_at' => '09:00'],
        ]])->assertStatus(422)->assertJsonValidationErrors('hours.0.closes_at');

        $this->putJson('/api/admin/working-hours', ['hours' => [
            ['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '17:00'],
            ['day_of_week' => 1, 'opens_at' => '09:00', 'closes_at' => '12:00'],
        ]])->assertStatus(422);

        // A failed update must not wipe the existing schedule.
        $this->getJson('/api/admin/working-hours')->assertJsonCount(5, 'data');
    }

    // ---- holidays ----------------------------------------------------

    public function test_holidays_close_a_day_and_deleting_them_reopens_it(): void
    {
        $id = $this->postJson('/api/admin/holidays', ['date' => '2026-12-07', 'reason' => 'Trip'])
            ->assertCreated()->json('data.id');

        $this->book('2026-12-07 10:00')->assertStatus(409);

        $this->deleteJson("/api/admin/holidays/{$id}")->assertNoContent();

        $this->book('2026-12-07 10:00')->assertCreated();
    }

    public function test_the_same_holiday_cannot_be_added_twice(): void
    {
        Holiday::create(['date' => '2026-12-07']);

        $this->postJson('/api/admin/holidays', ['date' => '2026-12-07'])
            ->assertStatus(422)->assertJsonValidationErrors('date');
    }

    // ---- bookings ----------------------------------------------------

    public function test_owner_can_list_and_filter_bookings(): void
    {
        $this->book('2026-12-07 10:00')->assertCreated();
        $this->book('2026-12-08 10:00')->assertCreated();
        Booking::factory()->create([
            'service_id' => $this->service->id,
            'starts_at' => '2026-12-09 10:00:00',
            'ends_at' => '2026-12-09 10:30:00',
            'status' => BookingStatus::Cancelled,
        ]);

        $this->getJson('/api/admin/bookings')->assertJsonCount(3, 'data');
        $this->getJson('/api/admin/bookings?status=cancelled')->assertJsonCount(1, 'data');
        $this->getJson('/api/admin/bookings?date=2026-12-08')->assertJsonCount(1, 'data');
        $this->getJson('/api/admin/bookings?from=2026-12-08&to=2026-12-09')->assertJsonCount(2, 'data');
        $this->getJson('/api/admin/bookings?status=banana')->assertStatus(422);
    }

    public function test_booking_status_workflow(): void
    {
        $id = $this->book('2026-12-07 10:00')->assertCreated()->json('data.reference');
        $booking = Booking::where('reference', $id)->first();

        $this->patchJson("/api/admin/bookings/{$booking->id}/confirm")
            ->assertOk()->assertJsonPath('data.status', 'confirmed');

        $this->patchJson("/api/admin/bookings/{$booking->id}/complete")
            ->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_invalid_status_transitions_are_rejected(): void
    {
        $booking = Booking::factory()->create(['service_id' => $this->service->id]);

        // pending -> completed is not allowed, it must be confirmed first
        $this->patchJson("/api/admin/bookings/{$booking->id}/complete")
            ->assertStatus(422)->assertJson(['code' => 'invalid_status_transition']);

        $this->patchJson("/api/admin/bookings/{$booking->id}/cancel")->assertOk();

        // a cancelled booking is final
        $this->patchJson("/api/admin/bookings/{$booking->id}/confirm")
            ->assertStatus(422)->assertJson(['code' => 'invalid_status_transition']);
    }

    public function test_owner_cancellation_frees_the_slot(): void
    {
        $reference = $this->book('2026-12-07 10:00')->json('data.reference');
        $id = Booking::where('reference', $reference)->value('id');

        $this->patchJson("/api/admin/bookings/{$id}/cancel")->assertOk();

        $this->book('2026-12-07 10:00')->assertCreated();
    }
}
