<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Service;
use App\Services\BookingService;
use Carbon\CarbonImmutable;

class BookingController extends Controller
{
    public function __construct(private BookingService $bookings) {}

    public function store(StoreBookingRequest $request)
    {
        $data = $request->validated();
        $service = Service::findOrFail($data['service_id']);
        $start = CarbonImmutable::parse($data['starts_at'], config('app.timezone'))
            ->setTimezone(config('app.timezone'));

        $booking = $this->bookings->create($service, $start, $data);

        return (new BookingResource($booking->load('service')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Booking $booking)
    {
        return new BookingResource($booking->load('service'));
    }

    public function cancel(Booking $booking)
    {
        return new BookingResource(
            $this->bookings->cancelByCustomer($booking)->load('service')
        );
    }
}
