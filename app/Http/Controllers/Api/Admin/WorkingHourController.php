<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\WorkingHoursRequest;
use App\Http\Resources\WorkingHourResource;
use App\Models\WorkingHour;
use Illuminate\Support\Facades\DB;

class WorkingHourController extends Controller
{
    public function index()
    {
        return WorkingHourResource::collection(WorkingHour::orderBy('day_of_week')->get());
    }

    /** Replaces the whole weekly schedule. Days not sent become closed days. */
    public function update(WorkingHoursRequest $request)
    {
        DB::transaction(function () use ($request) {
            WorkingHour::query()->delete();
            WorkingHour::insert(
                collect($request->validated('hours'))->map(fn ($h) => $h + [
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all()
            );
        });

        return WorkingHourResource::collection(WorkingHour::orderBy('day_of_week')->get());
    }
}
