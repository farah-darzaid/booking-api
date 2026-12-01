<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceResource;
use App\Models\Service;

class ServiceController extends Controller
{
    public function index()
    {
        return ServiceResource::collection(
            Service::where('is_active', true)->orderBy('name')->get()
        );
    }

    public function show(Service $service)
    {
        abort_unless($service->is_active, 404);

        return new ServiceResource($service);
    }
}
