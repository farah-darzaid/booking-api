<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function __construct(private BookingService $bookings) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(BookingStatus::class)],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $bookings = Booking::with('service')
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['date'] ?? null, fn ($q, $v) => $q->whereDate('starts_at', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('starts_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('starts_at', '<=', $v))
            ->orderBy('starts_at')
            ->paginate(20);

        return BookingResource::collection($bookings);
    }

    public function show(Booking $booking)
    {
        return new BookingResource($booking->load('service'));
    }

    public function confirm(Booking $booking)
    {
        return $this->moveTo($booking, BookingStatus::Confirmed);
    }

    public function complete(Booking $booking)
    {
        return $this->moveTo($booking, BookingStatus::Completed);
    }

    public function cancel(Booking $booking)
    {
        return $this->moveTo($booking, BookingStatus::Cancelled);
    }

    private function moveTo(Booking $booking, BookingStatus $status)
    {
        return new BookingResource(
            $this->bookings->transition($booking, $status)->load('service')
        );
    }
}
