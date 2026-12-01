<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\HolidayRequest;
use App\Http\Resources\HolidayResource;
use App\Models\Holiday;

class HolidayController extends Controller
{
    public function index()
    {
        return HolidayResource::collection(Holiday::orderBy('date')->get());
    }

    public function store(HolidayRequest $request)
    {
        return (new HolidayResource(Holiday::create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(Holiday $holiday)
    {
        $holiday->delete();

        return response()->noContent();
    }
}
