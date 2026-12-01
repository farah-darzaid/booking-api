<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Holiday;
use App\Models\Service;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Single source of truth for "which start times can be booked".
 * Both the availability endpoint and the booking endpoint use it,
 * so what a customer is offered is exactly what is accepted.
 */
class AvailabilityService
{
    public function timezone(): string
    {
        return config('app.timezone');
    }

    public function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $date, $this->timezone())->startOfDay();
    }

    /** Why the whole day is unavailable: "holiday", "closed", or null when open. */
    public function closedReason(CarbonImmutable $date): ?string
    {
        if (Holiday::whereDate('date', $date->toDateString())->exists()) {
            return 'holiday';
        }

        if (! WorkingHour::where('day_of_week', $date->dayOfWeek)->exists()) {
            return 'closed';
        }

        return null;
    }

    /**
     * Bookable start times for a service on a given day.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function slotsFor(Service $service, CarbonImmutable $date): Collection
    {
        $date = $date->startOfDay();
        $tz = $this->timezone();
        $now = CarbonImmutable::now($tz);

        if ($date->gt($now->addDays(config('booking.max_advance_days'))->startOfDay())) {
            return collect();
        }

        if ($this->closedReason($date) !== null) {
            return collect();
        }

        $hours = WorkingHour::where('day_of_week', $date->dayOfWeek)->first();
        $opens = $date->setTimeFromTimeString($hours->opens_at);
        $closes = $date->setTimeFromTimeString($hours->closes_at);
        $earliest = $now->addMinutes(config('booking.min_notice_minutes'));

        $taken = Booking::active()
            ->where('starts_at', '<', $closes)
            ->where('ends_at', '>', $opens)
            ->get(['starts_at', 'ends_at']);

        $step = max(1, (int) config('booking.slot_step_minutes'));
        $slots = collect();

        for ($start = $opens; $start->addMinutes($service->duration_minutes)->lte($closes); $start = $start->addMinutes($step)) {
            $end = $start->addMinutes($service->duration_minutes);

            if ($start->lt($earliest)) {
                continue;
            }

            // Overlap test: [start, end) intersects [b.starts_at, b.ends_at)
            if ($taken->contains(fn ($b) => $start->lt($b->ends_at) && $end->gt($b->starts_at))) {
                continue;
            }

            $slots->push($start);
        }

        return $slots;
    }

    public function isAvailable(Service $service, CarbonImmutable $start): bool
    {
        return $this->slotsFor($service, $start)->contains(fn ($slot) => $slot->equalTo($start));
    }
}
