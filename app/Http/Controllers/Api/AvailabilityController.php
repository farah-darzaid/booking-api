<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Models\Service;
use App\Services\AvailabilityService;

class AvailabilityController extends Controller
{
    public function __invoke(AvailabilityRequest $request, Service $service, AvailabilityService $availability)
    {
        abort_unless($service->is_active, 404);

        $date = $availability->date($request->validated('date'));
        $slots = $availability->slotsFor($service, $date);

        return response()->json([
            'date' => $date->toDateString(),
            'timezone' => $availability->timezone(),
            'service' => [
                'id' => $service->id,
                'name' => $service->name,
                'duration_minutes' => $service->duration_minutes,
            ],
            // null when the business is open that day
            'closed_reason' => $availability->closedReason($date),
            'slots' => $slots->map(fn ($start) => [
                'starts_at' => $start->toIso8601String(),
                'ends_at' => $start->addMinutes($service->duration_minutes)->toIso8601String(),
                'time' => $start->format('H:i'),
            ])->values(),
        ]);
    }
}
