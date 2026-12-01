<?php

use App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\ServiceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public API - used by customers
|--------------------------------------------------------------------------
*/
Route::middleware('throttle:public-api')->group(function () {
    Route::get('services', [ServiceController::class, 'index']);
    Route::get('services/{service}', [ServiceController::class, 'show']);
    Route::get('services/{service}/availability', AvailabilityController::class);
    Route::get('bookings/{booking:reference}', [BookingController::class, 'show']);
});

Route::middleware('throttle:bookings')->group(function () {
    Route::post('bookings', [BookingController::class, 'store']);
    Route::post('bookings/{booking:reference}/cancel', [BookingController::class, 'cancel']);
});

/*
|--------------------------------------------------------------------------
| Owner authentication
|--------------------------------------------------------------------------
*/
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
});

/*
|--------------------------------------------------------------------------
| Admin API - owner only
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->prefix('admin')->name('admin.')->group(function () {
    Route::apiResource('services', Admin\ServiceController::class);

    Route::get('working-hours', [Admin\WorkingHourController::class, 'index']);
    Route::put('working-hours', [Admin\WorkingHourController::class, 'update']);

    Route::apiResource('holidays', Admin\HolidayController::class)->only(['index', 'store', 'destroy']);

    Route::get('bookings', [Admin\BookingController::class, 'index']);
    Route::get('bookings/{booking}', [Admin\BookingController::class, 'show']);
    Route::patch('bookings/{booking}/confirm', [Admin\BookingController::class, 'confirm']);
    Route::patch('bookings/{booking}/complete', [Admin\BookingController::class, 'complete']);
    Route::patch('bookings/{booking}/cancel', [Admin\BookingController::class, 'cancel']);
});
