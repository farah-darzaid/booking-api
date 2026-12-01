<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Exceptions\ApiException;
use App\Models\Booking;
use App\Models\Service;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class BookingService
{
    public function __construct(private AvailabilityService $availability) {}

    /**
     * Create a booking, guaranteeing no two active bookings overlap.
     *
     * Overlap cannot be expressed as a unique index, so concurrent requests
     * are serialised with a row lock on that weekday's working-hours row.
     * The availability check runs *after* the lock is held, inside the same
     * transaction, so it always sees bookings committed by the request that
     * held the lock before us.
     */
    public function create(Service $service, CarbonImmutable $start, array $data): Booking
    {
        return DB::transaction(function () use ($service, $start, $data) {
            $hours = WorkingHour::where('day_of_week', $start->dayOfWeek)->lockForUpdate()->first();

            if (! $hours || ! $this->availability->isAvailable($service, $start)) {
                throw ApiException::slotUnavailable();
            }

            return Booking::create([
                'service_id' => $service->id,
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'customer_email' => $data['customer_email'] ?? null,
                'notes' => $data['notes'] ?? null,
                'starts_at' => $start,
                'ends_at' => $start->addMinutes($service->duration_minutes),
                'status' => BookingStatus::Pending,
            ]);
        });
    }

    public function transition(Booking $booking, BookingStatus $to): Booking
    {
        if (! $booking->status->canTransitionTo($to)) {
            throw ApiException::invalidTransition($booking->status, $to);
        }

        $booking->update(['status' => $to]);

        return $booking;
    }

    /** Customer-initiated cancellation: only future, still-active bookings. */
    public function cancelByCustomer(Booking $booking): Booking
    {
        if (! $booking->status->isActive() || $booking->starts_at->isPast()) {
            throw ApiException::cannotCancel();
        }

        return $this->transition($booking, BookingStatus::Cancelled);
    }
}
